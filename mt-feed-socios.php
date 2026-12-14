<?php
/**
 * Plugin Name:       MT Feed Socios
 * Plugin URI:        https://github.com/MasterTutoriales/mt-plugins
 * Description:       Feed RSS privado para agregadores autorizados (Squid, etc.), general o por categoría. Cada categoría va completa o en avance con enlace a la guía. Cada socio tiene su propio token; sin un token válido el feed responde 404. El feed público sigue mostrando solo el extracto.
 * Version:           1.4.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Angel I. Matos Rivas
 * Author URI:        https://mastertutoriales.com/
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Update URI:        false
 * Text Domain:       mt-feed-socios
 *
 * SPDX-FileCopyrightText: 2026 Angel I. Matos Rivas <https://mastertutoriales.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * MT Feed Socios - Feed RSS privado con texto completo para agregadores autorizados de MasterTutoriales
 * Copyright (C) 2026 Angel I. Matos Rivas <https://mastertutoriales.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const MT_FS_VERSION = '1.4.0';
const MT_FS_OPTION  = 'mt_feed_socios_tokens'; // [ sha256(token) => [ 'label' => etiqueta, 'enc' => token cifrado ] ]
const MT_FS_FEED    = 'mt-socios';
const MT_FS_BORRAR  = 'mt_feed_socios_borrar_datos'; // 1 = borrar todo al eliminar el plugin (uninstall.php).
const MT_FS_MODOS   = 'mt_feed_socios_modos'; // [ term_id => 'completo' | 'avance' ]
const MT_FS_PCT     = 'mt_feed_socios_avance_pct'; // Parte del artículo en el avance (30–70 %).
const MT_FS_CONTAR  = 'mt_feed_socios_contador'; // 1 = contar las descargas del feed (por defecto).
const MT_FS_STATS   = 'mt_feed_socios_stats'; // [ socio => [ total, ultimo, dias[Y-m-d], fb, fb_ultimo ] ] — sin IP ni user-agent.
const MT_FS_FB      = 'mt_feed_socios_feedburner'; // [ socio => URL pública de FeedBurner ]
const MT_FS_DIAS    = 30; // Días de estadísticas que se guardan.
const MT_FS_CIFRADO = 'mtfs1:'; // Prefijo del token cifrado (solo para volver a mostrar la URL).

/* -------------------------------------------------------------------------
 * Activación: primer socio (squid) y reglas de reescritura.
 * ---------------------------------------------------------------------- */
register_activation_hook(
	__FILE__,
	function () {
		mt_fs_migrar();
		$tokens = get_option( MT_FS_OPTION );
		if ( ! is_array( $tokens ) || empty( $tokens ) ) {
			update_option( MT_FS_OPTION, mt_fs_entrada_nueva( array(), mt_fs_new_token(), 'squid' ), false );
		}
		add_option( MT_FS_BORRAR, 0, '', false );
		mt_fs_register_feed();
		flush_rewrite_rules();
	}
);

register_deactivation_hook(
	__FILE__,
	function () {
		flush_rewrite_rules();
	}
);

function mt_fs_new_token() {
	return bin2hex( random_bytes( 24 ) ); // 48 caracteres hexadecimales.
}

/* -------------------------------------------------------------------------
 * Tokens guardados sin texto en claro.
 *
 * Para comprobar un token basta su huella SHA-256: los tokens son 24 bytes
 * aleatorios, así que la huella no se puede invertir y no depende de ninguna
 * clave (si cambian las claves de wp-config.php, las URL siguen funcionando).
 * Además se guarda una copia cifrada (libsodium, clave derivada de wp_salt)
 * solo para poder volver a mostrar la URL en esta pantalla.
 * ---------------------------------------------------------------------- */

/** Huella del token: es la clave del array guardado. */
function mt_fs_huella( $token ) {
	return hash( 'sha256', (string) $token );
}

/** Clave de 32 bytes para cifrar las copias de los tokens. */
function mt_fs_clave_cifrado() {
	return hash_hkdf( 'sha256', wp_salt( 'auth' ) . '|' . wp_salt( 'secure_auth' ), SODIUM_CRYPTO_SECRETBOX_KEYBYTES, 'mt-feed-socios|tokens|v1' );
}

/** Cifra un token. Cadena vacía si no se puede (la URL no se podrá mostrar, pero el token sigue valiendo). */
function mt_fs_cifrar( $texto ) {
	try {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return MT_FS_CIFRADO . base64_encode( $nonce . sodium_crypto_secretbox( (string) $texto, $nonce, mt_fs_clave_cifrado() ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Formato de almacenamiento, no ofuscación.
	} catch ( Exception $e ) {
		return '';
	}
}

/** Descifra la copia de un token. Null si no se puede (copia vacía o claves de wp-config.php cambiadas). */
function mt_fs_descifrar( $valor ) {
	$valor = (string) $valor;
	if ( 0 !== strpos( $valor, MT_FS_CIFRADO ) ) {
		return null;
	}
	$raw = base64_decode( substr( $valor, strlen( MT_FS_CIFRADO ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Formato de almacenamiento, no ofuscación.
	if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES ) {
		return null;
	}
	try {
		$plano = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), mt_fs_clave_cifrado() );
	} catch ( Exception $e ) {
		return null;
	}
	return false === $plano ? null : $plano;
}

/** Añade un socio al array de tokens y lo devuelve. */
function mt_fs_entrada_nueva( $tokens, $token, $label ) {
	$tokens[ mt_fs_huella( $token ) ] = array(
		'label' => (string) $label,
		'enc'   => mt_fs_cifrar( $token ),
	);
	return $tokens;
}

/**
 * Migración de la 1.3.x ( [ token => etiqueta ] ): mismo token, mismas URL.
 * Solo cambia cómo se guarda. Las entradas ya migradas no se tocan.
 */
function mt_fs_migrar() {
	$tokens = get_option( MT_FS_OPTION );
	if ( ! is_array( $tokens ) || ! $tokens ) {
		return;
	}
	$nuevo   = array();
	$cambios = false;
	foreach ( $tokens as $clave => $valor ) {
		if ( is_array( $valor ) && isset( $valor['label'] ) ) {
			$nuevo[ (string) $clave ] = array(
				'label' => (string) $valor['label'],
				'enc'   => isset( $valor['enc'] ) ? (string) $valor['enc'] : '',
			);
			continue;
		}
		$nuevo   = mt_fs_entrada_nueva( $nuevo, (string) $clave, (string) $valor );
		$cambios = true;
	}
	if ( $cambios ) {
		update_option( MT_FS_OPTION, $nuevo, false );
	}
}
add_action( 'init', 'mt_fs_migrar', 1 );

/** [ huella => [ 'label' => …, 'enc' => … ] ] */
function mt_fs_tokens() {
	$tokens = get_option( MT_FS_OPTION, array() );
	if ( ! is_array( $tokens ) ) {
		return array();
	}
	$salida = array();
	foreach ( $tokens as $huella => $valor ) {
		if ( is_array( $valor ) && isset( $valor['label'] ) ) {
			$salida[ (string) $huella ] = array(
				'label' => (string) $valor['label'],
				'enc'   => isset( $valor['enc'] ) ? (string) $valor['enc'] : '',
			);
		}
	}
	return $salida;
}

/** [ huella => etiqueta ] */
function mt_fs_etiquetas() {
	return array_map(
		function ( $t ) {
			return $t['label'];
		},
		mt_fs_tokens()
	);
}

add_action( 'init', 'mt_fs_register_feed' );
function mt_fs_register_feed() {
	add_feed( MT_FS_FEED, 'mt_fs_render' );
}

/** Devuelve la etiqueta del socio si el token es válido, o false. */
function mt_fs_label_for_request() {
	$given = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	if ( '' === $given ) {
		return false;
	}
	$huella = mt_fs_huella( $given );
	foreach ( mt_fs_tokens() as $guardada => $datos ) {
		if ( hash_equals( (string) $guardada, $huella ) ) {
			return (string) $datos['label'];
		}
	}
	return false;
}

/* -------------------------------------------------------------------------
 * Completo o avance, por categoría.
 * ---------------------------------------------------------------------- */

/** Porcentaje del artículo que se envía en el avance. */
function mt_fs_avance_pct() {
	$pct = (int) get_option( MT_FS_PCT, 50 );
	return max( 30, min( 70, $pct ? $pct : 50 ) );
}

/**
 * Modo de una categoría: lo guardado en los ajustes o, si no hay nada,
 * «completo» para las categorías de códigos y «avance» para el resto.
 *
 * @param WP_Term $term Categoría.
 */
function mt_fs_modo_categoria( $term ) {
	$modos = get_option( MT_FS_MODOS, array() );
	if ( is_array( $modos ) && isset( $modos[ $term->term_id ] ) && in_array( $modos[ $term->term_id ], array( 'completo', 'avance' ), true ) ) {
		return $modos[ $term->term_id ];
	}
	return 0 === strpos( $term->slug, 'codigos' ) ? 'completo' : 'avance';
}

/**
 * Categoría que decide el modo de un artículo: la principal de Rank Math
 * si la tiene, si no la primera.
 *
 * @param int $post_id Artículo.
 * @return WP_Term|null
 */
function mt_fs_categoria_principal( $post_id ) {
	$cats = get_the_category( $post_id );
	if ( empty( $cats ) ) {
		return null;
	}
	$principal = (int) get_post_meta( $post_id, 'rank_math_primary_category', true );
	if ( $principal ) {
		foreach ( $cats as $cat ) {
			if ( (int) $cat->term_id === $principal ) {
				return $cat;
			}
		}
	}
	return $cats[0];
}

/** Quita anuncios y scripts del contenido del feed. */
function mt_fs_clean_html( $html ) {
	if ( '' === trim( $html ) || ! class_exists( 'DOMDocument' ) ) {
		return preg_replace( '#<script\b[^>]*>.*?</script>#is', '', $html );
	}
	list( $doc, $root ) = mt_fs_dom( $html );

	$xpath  = new DOMXPath( $doc );
	$remove = $xpath->query(
		'//script | //noscript | //style | //ins[contains(concat(" ", normalize-space(@class), " "), " adsbygoogle ")]'
		. ' | //*[contains(concat(" ", normalize-space(@class), " "), " mt-anuncio ")]'
		. ' | //*[contains(@class, "sharedaddy") or contains(@class, "jp-relatedposts") or contains(@class, "wordads")]'
		. ' | //*[contains(concat(" ", normalize-space(@class), " "), " wp-block-rank-math-toc-block ")]' // Índice: sus enlaces #ancla no sirven fuera de MT.
	);
	foreach ( iterator_to_array( $remove ) as $node ) {
		if ( $node->parentNode ) {
			$node->parentNode->removeChild( $node );
		}
	}

	$out = '';
	if ( $root ) {
		foreach ( $root->childNodes as $child ) {
			$out .= $doc->saveHTML( $child );
		}
	}
	return $out;
}

/** Carga un fragmento HTML en un DOMDocument dentro de <div id="mtfs-root">. */
function mt_fs_dom( $html ) {
	$doc  = new DOMDocument();
	$prev = libxml_use_internal_errors( true );
	$doc->loadHTML( '<?xml encoding="utf-8"?><div id="mtfs-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
	libxml_clear_errors();
	libxml_use_internal_errors( $prev );
	return array( $doc, $doc->getElementById( 'mtfs-root' ) );
}

function mt_fs_text_len( $node ) {
	$text = preg_replace( '/\s+/u', ' ', trim( (string) $node->textContent ) );
	return function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );
}

function mt_fs_is_heading( $node ) {
	return $node instanceof DOMElement && in_array( strtolower( $node->nodeName ), array( 'h2', 'h3' ), true );
}

/**
 * Avance del artículo: corta solo entre bloques de primer nivel (nunca a mitad
 * de una lista, una tabla o un paso), al final de una sección cuando se puede,
 * y añade el enlace a la guía completa con los apartados que faltan.
 *
 * @param string $html  Contenido ya limpio.
 * @param int    $pct   Porcentaje del texto que se envía.
 * @param string $link  URL del artículo (con UTM).
 * @return string HTML del avance, o el original si es demasiado corto para cortarlo.
 */
function mt_fs_avance( $html, $pct, $link ) {
	if ( '' === trim( $html ) || ! class_exists( 'DOMDocument' ) ) {
		return $html;
	}
	list( $doc, $root ) = mt_fs_dom( $html );
	if ( ! $root ) {
		return $html;
	}

	$nodes = array();
	$total = 0;
	foreach ( $root->childNodes as $child ) {
		if ( XML_TEXT_NODE === $child->nodeType && '' === trim( $child->textContent ) ) {
			continue;
		}
		if ( XML_COMMENT_NODE === $child->nodeType ) {
			continue;
		}
		$len     = mt_fs_text_len( $child );
		$nodes[] = array( $child, $len );
		$total  += $len;
	}
	if ( count( $nodes ) < 4 || $total < 1200 ) {
		return $html; // Artículo corto: va completo.
	}

	$target = $total * $pct / 100;
	$limit  = $total * min( 85, $pct + 20 ) / 100; // Hasta dónde se busca el final de la sección.
	$sum    = 0;
	$cut    = count( $nodes );
	$primer = null; // Primer punto en que ya se llega al objetivo.
	foreach ( $nodes as $i => $item ) {
		if ( $sum >= $target ) {
			if ( null === $primer ) {
				$primer = $i;
			}
			// Ya hay suficiente: se corta antes del siguiente título, o aquí si la sección es muy larga.
			if ( mt_fs_is_heading( $item[0] ) || $sum >= $limit ) {
				$cut = $i;
				break;
			}
		}
		$sum += $item[1];
	}
	if ( $cut >= count( $nodes ) && null !== $primer ) {
		$cut = $primer; // No hay más títulos: se corta en el primer punto posible.
	}
	// Nunca terminar con un título suelto.
	while ( $cut > 1 && mt_fs_is_heading( $nodes[ $cut - 1 ][0] ) ) {
		--$cut;
	}
	if ( $cut >= count( $nodes ) ) {
		return $html;
	}

	$out    = '';
	$faltan = array();
	foreach ( $nodes as $i => $item ) {
		if ( $i < $cut ) {
			$out .= $doc->saveHTML( $item[0] );
		} elseif ( $item[0] instanceof DOMElement && 'h2' === strtolower( $item[0]->nodeName ) ) {
			$titulo = trim( preg_replace( '/\s+/u', ' ', $item[0]->textContent ) );
			if ( '' !== $titulo && ! preg_match( '/^(Más |Artículos relacionados|Todos los )/iu', $titulo ) ) {
				$faltan[] = $titulo;
			}
		}
	}

	$out .= '<hr>';
	$out .= '<p><strong>Esto es solo la primera parte de la guía.</strong> Sigue leyendo en MasterTutoriales: <a href="' . esc_url( $link ) . '">ver la guía completa →</a></p>';
	if ( $faltan ) {
		$out .= '<p>En la guía completa:</p><ul>';
		foreach ( array_slice( $faltan, 0, 8 ) as $titulo ) {
			$out .= '<li>' . esc_html( $titulo ) . '</li>';
		}
		$out .= '</ul>';
	}
	return $out;
}

function mt_fs_cdata( $text ) {
	return '<![CDATA[' . str_replace( ']]>', ']]]]><![CDATA[>', $text ) . ']]>';
}

/** Categorías que se pueden pedir por separado (con artículos publicados). */
function mt_fs_categorias() {
	$terms = get_categories(
		array(
			'hide_empty' => true,
			'orderby'    => 'name',
		)
	);
	return is_array( $terms ) ? $terms : array();
}

function mt_fs_not_found() {
	global $wp_query;
	$wp_query->set_404();
	status_header( 404 );
	nocache_headers();
	header( 'X-Robots-Tag: noindex, nofollow', true );
	header( 'X-Content-Type-Options: nosniff', true );
	header( 'Content-Type: text/plain; charset=UTF-8', true );
	echo 'Not found';
	exit;
}

/* -------------------------------------------------------------------------
 * Estadísticas: solo números y fechas, nunca IP, user-agent ni cookies.
 * Solo se cuenta después de validar el token, así que nadie sin la URL
 * privada puede escribir en la base de datos.
 * ---------------------------------------------------------------------- */

function mt_fs_contador_activo() {
	return 1 === (int) get_option( MT_FS_CONTAR, 1 );
}

function mt_fs_stats() {
	$stats = get_option( MT_FS_STATS, array() );
	return is_array( $stats ) ? $stats : array();
}

/** ¿La petición la hace el robot de FeedBurner? Solo se mira, no se guarda. */
function mt_fs_es_feedburner() {
	$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) $_SERVER['HTTP_USER_AGENT'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Solo se compara, nunca se guarda ni se muestra.
	return false !== stripos( $ua, 'feedburner' );
}

/**
 * Suma una descarga al socio. Tamaño fijo: un registro por socio con los últimos MT_FS_DIAS días.
 *
 * @param string $label Nombre del socio (no el token).
 */
function mt_fs_contar( $label ) {
	if ( ! mt_fs_contador_activo() ) {
		return;
	}
	$label = sanitize_key( $label );
	if ( '' === $label ) {
		return;
	}
	$stats = mt_fs_stats();
	$s     = isset( $stats[ $label ] ) && is_array( $stats[ $label ] ) ? $stats[ $label ] : array();
	$hoy   = wp_date( 'Y-m-d' );
	$dias  = isset( $s['dias'] ) && is_array( $s['dias'] ) ? $s['dias'] : array();

	$dias[ $hoy ] = ( isset( $dias[ $hoy ] ) ? (int) $dias[ $hoy ] : 0 ) + 1;
	krsort( $dias );
	$dias = array_slice( $dias, 0, MT_FS_DIAS, true );

	$s['dias']   = array_map( 'intval', $dias );
	$s['total']  = ( isset( $s['total'] ) ? (int) $s['total'] : 0 ) + 1;
	$s['ultimo'] = time();
	if ( mt_fs_es_feedburner() ) {
		$s['fb']        = ( isset( $s['fb'] ) ? (int) $s['fb'] : 0 ) + 1;
		$s['fb_ultimo'] = time();
	}
	$stats[ $label ] = $s;
	update_option( MT_FS_STATS, $stats, false );
}

/** Resumen de un socio para la pantalla de ajustes. */
function mt_fs_resumen( $label ) {
	$stats = mt_fs_stats();
	$s     = isset( $stats[ $label ] ) && is_array( $stats[ $label ] ) ? $stats[ $label ] : array();
	$dias  = isset( $s['dias'] ) && is_array( $s['dias'] ) ? $s['dias'] : array();
	$hoy   = wp_date( 'Y-m-d' );
	$desde = wp_date( 'Y-m-d', time() - 6 * DAY_IN_SECONDS );
	$siete = 0;
	foreach ( $dias as $dia => $n ) {
		if ( $dia >= $desde ) {
			$siete += (int) $n;
		}
	}
	return array(
		'ultimo'    => isset( $s['ultimo'] ) ? (int) $s['ultimo'] : 0,
		'hoy'       => isset( $dias[ $hoy ] ) ? (int) $dias[ $hoy ] : 0,
		'siete'     => $siete,
		'treinta'   => array_sum( array_map( 'intval', $dias ) ),
		'total'     => isset( $s['total'] ) ? (int) $s['total'] : 0,
		'fb'        => isset( $s['fb'] ) ? (int) $s['fb'] : 0,
		'fb_ultimo' => isset( $s['fb_ultimo'] ) ? (int) $s['fb_ultimo'] : 0,
	);
}

function mt_fs_feedburner_urls() {
	$fb = get_option( MT_FS_FB, array() );
	return is_array( $fb ) ? $fb : array();
}

/**
 * Valida una URL de FeedBurner: solo https://feeds.feedburner.com/nombre.
 *
 * @param string $url URL escrita en los ajustes.
 * @return string URL limpia o ''.
 */
function mt_fs_limpiar_feedburner( $url ) {
	$url = trim( (string) $url );
	if ( preg_match( '#^https?://feeds\.feedburner\.com/([A-Za-z0-9_\-/]{1,100})/?$#', $url, $m ) ) {
		return 'https://feeds.feedburner.com/' . trim( $m[1], '/' );
	}
	return '';
}

/* -------------------------------------------------------------------------
 * Feed.
 * ---------------------------------------------------------------------- */
function mt_fs_render() {
	$label = mt_fs_label_for_request();

	if ( false === $label ) {
		mt_fs_not_found();
	}

	// Feed por categoría: &cat=slug (una sola categoría, con sus subcategorías).
	$cat_term = null;
	$cat_slug = isset( $_GET['cat'] ) ? sanitize_title( wp_unslash( $_GET['cat'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	if ( '' !== $cat_slug ) {
		$cat_term = get_category_by_slug( $cat_slug );
		if ( ! $cat_term ) {
			mt_fs_not_found();
		}
	}

	mt_fs_contar( $label );

	header( 'Content-Type: application/rss+xml; charset=UTF-8', true );
	header( 'X-Robots-Tag: noindex, nofollow, noarchive', true );
	header( 'Cache-Control: private, max-age=300', true );
	header( 'X-Content-Type-Options: nosniff', true );

	$utm = array(
		'utm_source'   => sanitize_key( $label ),
		'utm_medium'   => 'agregador',
		'utm_campaign' => 'feed-socios',
	);

	$args = array(
		'post_type'           => 'post',
		'post_status'         => 'publish',
		'posts_per_page'      => 30,
		'ignore_sticky_posts' => true,
		'has_password'        => false,
		'no_found_rows'       => true,
	);
	if ( $cat_term ) {
		$args['cat'] = (int) $cat_term->term_id;
	}
	$query = new WP_Query( $args );

	$year    = gmdate( 'Y' );
	$icon    = get_site_icon_url( 512 );
	$updated = $query->have_posts() ? get_post_modified_time( 'r', true, $query->posts[0] ) : gmdate( 'r' );
	$title   = get_bloginfo( 'name' ) . ( $cat_term ? ' – ' . $cat_term->name : '' );
	$home    = $cat_term ? get_category_link( $cat_term ) : home_url( '/' );
	$pct     = mt_fs_avance_pct();

	echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
	?>
<rss version="2.0" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:media="http://search.yahoo.com/mrss/">
<channel>
	<title><?php echo esc_html( $title ); ?></title>
	<link><?php echo esc_url( add_query_arg( $utm, $home ) ); // nosemgrep: php.lang.security.injection.echoed-request.echoed-request -- esc_url(); $home es get_category_link() de una categoría existente. ?></link>
	<description><?php echo esc_html( $cat_term && $cat_term->description ? wp_strip_all_tags( $cat_term->description ) : get_bloginfo( 'description' ) ); ?></description>
	<language>es</language>
	<lastBuildDate><?php echo esc_html( $updated ); ?></lastBuildDate>
	<copyright>© <?php echo esc_html( $year ); ?> MasterTutoriales. Textos: CC BY-NC-ND 4.0. Imágenes: todos los derechos reservados.</copyright>
	<?php if ( $icon ) : ?>
	<image>
		<url><?php echo esc_url( $icon ); ?></url>
		<title><?php echo esc_html( $title ); ?></title>
		<link><?php echo esc_url( $home ); // nosemgrep: php.lang.security.injection.echoed-request.echoed-request -- esc_url(); $home es get_category_link() de una categoría existente. ?></link>
	</image>
	<?php endif; ?>
	<?php
	while ( $query->have_posts() ) :
		$query->the_post();
		$permalink = get_permalink();
		$link      = add_query_arg( $utm, $permalink );
		$content   = apply_filters( 'the_content', get_the_content() );
		$content   = mt_fs_clean_html( $content );
		$principal = mt_fs_categoria_principal( get_the_ID() );
		if ( $principal && 'avance' === mt_fs_modo_categoria( $principal ) ) {
			$content = mt_fs_avance( $content, $pct, $link );
		}
		$content  .= '<p>Publicado originalmente en <a href="' . esc_url( $link ) . '">MasterTutoriales</a>. Texto bajo licencia CC BY-NC-ND 4.0; imágenes: todos los derechos reservados.</p>';
		$excerpt   = wp_strip_all_tags( get_the_excerpt() );
		$thumb_id  = get_post_thumbnail_id();
		$thumb     = $thumb_id ? wp_get_attachment_image_src( $thumb_id, 'full' ) : false;
		$thumb_alt = $thumb_id ? get_post_meta( $thumb_id, '_wp_attachment_image_alt', true ) : '';
		$mime      = $thumb_id ? get_post_mime_type( $thumb_id ) : '';
		?>
	<item>
		<title><?php echo esc_html( wp_strip_all_tags( get_the_title() ) ); ?></title>
		<link><?php echo esc_url( $link ); ?></link>
		<guid isPermaLink="true"><?php echo esc_url( $permalink ); ?></guid>
		<pubDate><?php echo esc_html( get_post_time( 'r', true ) ); ?></pubDate>
		<dc:creator><?php echo mt_fs_cdata( get_the_author() ); // phpcs:ignore WordPress.Security.EscapeOutput ?></dc:creator>
		<?php foreach ( (array) get_the_category() as $cat ) : ?>
		<category><?php echo mt_fs_cdata( $cat->name ); // phpcs:ignore WordPress.Security.EscapeOutput ?></category>
		<?php endforeach; ?>
		<description><?php echo mt_fs_cdata( $excerpt ); // phpcs:ignore WordPress.Security.EscapeOutput ?></description>
		<content:encoded><?php echo mt_fs_cdata( $content ); // phpcs:ignore WordPress.Security.EscapeOutput ?></content:encoded>
		<?php if ( $thumb ) : ?>
		<media:content url="<?php echo esc_url( $thumb[0] ); ?>" medium="image"<?php echo $mime ? ' type="' . esc_attr( $mime ) . '"' : ''; ?> width="<?php echo (int) $thumb[1]; ?>" height="<?php echo (int) $thumb[2]; ?>">
			<?php if ( $thumb_alt ) : ?><media:description><?php echo mt_fs_cdata( $thumb_alt ); // phpcs:ignore WordPress.Security.EscapeOutput ?></media:description><?php endif; ?>
		</media:content>
		<?php endif; ?>
	</item>
		<?php
	endwhile;
	wp_reset_postdata();
	?>
</channel>
</rss>
	<?php
	exit;
}

/* -------------------------------------------------------------------------
 * Ajustes → MT Feed Socios (solo administradores).
 * ---------------------------------------------------------------------- */
add_action(
	'admin_menu',
	function () {
		add_options_page( 'MT Feed Socios', 'MT Feed Socios', 'manage_options', 'mt-feed-socios', 'mt_fs_admin_page' );
	}
);

function mt_fs_admin_url( $args = array() ) {
	return add_query_arg( array_merge( array( 'page' => 'mt-feed-socios' ), $args ), admin_url( 'options-general.php' ) );
}

add_action( 'admin_post_mt_fs_add', 'mt_fs_handle_add' );
function mt_fs_handle_add() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'No autorizado' );
	}
	check_admin_referer( 'mt_fs_add' );
	$label = isset( $_POST['label'] ) ? sanitize_key( wp_unslash( $_POST['label'] ) ) : '';
	if ( '' !== $label ) {
		update_option( MT_FS_OPTION, mt_fs_entrada_nueva( mt_fs_tokens(), mt_fs_new_token(), $label ), false );
	}
	wp_safe_redirect( mt_fs_admin_url() );
	exit;
}

add_action( 'admin_post_mt_fs_revoke', 'mt_fs_handle_revoke' );
function mt_fs_handle_revoke() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'No autorizado' );
	}
	check_admin_referer( 'mt_fs_revoke' );
	$huella = isset( $_POST['huella'] ) ? strtolower( (string) preg_replace( '/[^a-f0-9]/i', '', sanitize_text_field( wp_unslash( $_POST['huella'] ) ) ) ) : '';
	$tokens = mt_fs_tokens();
	$label  = isset( $tokens[ $huella ] ) ? (string) $tokens[ $huella ]['label'] : '';
	unset( $tokens[ $huella ] );
	update_option( MT_FS_OPTION, $tokens, false );
	if ( '' !== $label && ! in_array( $label, mt_fs_etiquetas(), true ) ) {
		$stats = mt_fs_stats();
		$fb    = mt_fs_feedburner_urls();
		unset( $stats[ $label ], $fb[ $label ] );
		update_option( MT_FS_STATS, $stats, false );
		update_option( MT_FS_FB, $fb, false );
	}
	wp_safe_redirect( mt_fs_admin_url() );
	exit;
}

add_action( 'admin_post_mt_fs_feedburner', 'mt_fs_handle_feedburner' );
function mt_fs_handle_feedburner() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'No autorizado' );
	}
	check_admin_referer( 'mt_fs_feedburner' );
	$label = isset( $_POST['label'] ) ? sanitize_key( wp_unslash( $_POST['label'] ) ) : '';
	$url   = isset( $_POST['feedburner'] ) ? mt_fs_limpiar_feedburner( sanitize_text_field( wp_unslash( $_POST['feedburner'] ) ) ) : '';
	$args  = array( 'mt-fs-guardado' => 1 );
	if ( '' !== $label && in_array( $label, mt_fs_etiquetas(), true ) ) {
		$fb = mt_fs_feedburner_urls();
		if ( '' === $url ) {
			if ( ! empty( $_POST['feedburner'] ) ) {
				$args = array( 'mt-fs-fb-error' => 1 );
			}
			unset( $fb[ $label ] );
		} else {
			$fb[ $label ] = $url;
		}
		update_option( MT_FS_FB, $fb, false );
	}
	wp_safe_redirect( mt_fs_admin_url( $args ) );
	exit;
}

add_action( 'admin_post_mt_fs_estadisticas', 'mt_fs_handle_estadisticas' );
function mt_fs_handle_estadisticas() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'No autorizado' );
	}
	check_admin_referer( 'mt_fs_estadisticas' );
	update_option( MT_FS_CONTAR, empty( $_POST['contar'] ) ? 0 : 1, false );
	if ( ! empty( $_POST['reiniciar'] ) ) {
		delete_option( MT_FS_STATS );
	}
	wp_safe_redirect( mt_fs_admin_url( array( 'mt-fs-guardado' => 1 ) ) );
	exit;
}

add_action( 'admin_post_mt_fs_contenido', 'mt_fs_handle_contenido' );
function mt_fs_handle_contenido() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'No autorizado' );
	}
	check_admin_referer( 'mt_fs_contenido' );
	$enviados = isset( $_POST['modo'] ) && is_array( $_POST['modo'] ) ? wp_unslash( $_POST['modo'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$modos    = array();
	foreach ( $enviados as $term_id => $modo ) {
		$term_id = absint( $term_id );
		$modo    = sanitize_key( $modo );
		if ( $term_id && in_array( $modo, array( 'completo', 'avance' ), true ) ) {
			$modos[ $term_id ] = $modo;
		}
	}
	update_option( MT_FS_MODOS, $modos, false );
	$pct = isset( $_POST['pct'] ) ? absint( $_POST['pct'] ) : 50;
	update_option( MT_FS_PCT, max( 30, min( 70, $pct ) ), false );
	wp_safe_redirect( mt_fs_admin_url( array( 'mt-fs-guardado' => 1 ) ) );
	exit;
}

add_action( 'admin_post_mt_fs_settings', 'mt_fs_handle_settings' );
function mt_fs_handle_settings() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'No autorizado' );
	}
	check_admin_referer( 'mt_fs_settings' );
	$borrar = empty( $_POST['borrar_datos'] ) ? 0 : 1;
	update_option( MT_FS_BORRAR, $borrar, false );
	wp_safe_redirect( mt_fs_admin_url( array( 'mt-fs-guardado' => 1 ) ) );
	exit;
}

function mt_fs_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$base = home_url( '/feed/' . MT_FS_FEED . '/' );
	$cats = mt_fs_categorias();
	$pct  = mt_fs_avance_pct();
	?>
	<div class="wrap mt-fs">
		<?php mt_fs_marca( 'MT Feed Socios ' . MT_FS_VERSION ); ?>
		<h1>MT Feed Socios</h1>
		<?php if ( isset( $_GET['mt-fs-guardado'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<div class="notice notice-success is-dismissible"><p>Ajustes guardados.</p></div>
		<?php endif; ?>
		<?php if ( isset( $_GET['mt-fs-fb-error'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<div class="notice notice-error is-dismissible"><p>La dirección de FeedBurner no es válida. Debe tener la forma https://feeds.feedburner.com/nombre. No se ha guardado.</p></div>
		<?php endif; ?>
		<p>Feed RSS privado, solo para agregadores autorizados. Cada socio tiene su propia URL, general o por categoría; si la revocas, todas sus URL dejan de funcionar al momento. Sin token válido, el feed responde 404. No compartas estas URL en público.</p>

		<h2>Socios</h2>
		<table class="widefat striped" style="max-width:1100px">
			<thead><tr><th style="width:140px">Socio</th><th>URL del feed</th><th style="width:90px"></th></tr></thead>
			<tbody>
			<?php if ( ! mt_fs_tokens() ) : ?>
				<tr><td colspan="3">Todavía no hay socios.</td></tr>
			<?php endif; ?>
			<?php foreach ( mt_fs_tokens() as $huella => $datos ) : ?>
				<?php
				$label = $datos['label'];
				$token = mt_fs_descifrar( $datos['enc'] );
				$url   = null === $token ? '' : add_query_arg( 'token', $token, $base );
				$r   = mt_fs_resumen( $label );
				$fb  = mt_fs_feedburner_urls();
				$fbu = isset( $fb[ $label ] ) ? $fb[ $label ] : '';
				?>
				<tr>
					<td>
						<strong><?php echo esc_html( $label ); ?></strong>
						<?php if ( mt_fs_contador_activo() ) : ?>
						<div class="mt-fs-stats">
							<?php if ( $r['ultimo'] ) : ?>
								Último acceso: hace <?php echo esc_html( human_time_diff( $r['ultimo'] ) ); ?><br>
							<?php else : ?>
								Aún sin accesos<br>
							<?php endif; ?>
							Hoy: <?php echo (int) $r['hoy']; ?> · 7 días: <?php echo (int) $r['siete']; ?><br>
							30 días: <?php echo (int) $r['treinta']; ?> · Total: <?php echo (int) $r['total']; ?>
							<?php if ( $r['fb'] ) : ?>
								<br>Vía FeedBurner: <?php echo (int) $r['fb']; ?> (hace <?php echo esc_html( human_time_diff( $r['fb_ultimo'] ) ); ?>)
							<?php endif; ?>
						</div>
						<?php endif; ?>
					</td>
					<td>
						<?php if ( '' === $url ) : ?>
						<p class="description"><strong>No se puede mostrar la URL</strong> (las claves de seguridad de WordPress han cambiado o el token se guardó sin copia). La URL que ya tiene el socio sigue funcionando. Si la necesitas, revoca este socio y créalo de nuevo: tendrá una URL nueva.</p>
						<?php else : ?>
						<label class="mt-fs-url"><span>Todo</span><input type="text" readonly class="large-text code" onclick="this.select()" value="<?php echo esc_attr( $url ); ?>"></label>
						<?php endif; ?>
						<?php if ( $cats && '' !== $url ) : ?>
						<details>
							<summary>Feeds por categoría (<?php echo (int) count( $cats ); ?>)</summary>
							<?php foreach ( $cats as $cat ) : ?>
								<label class="mt-fs-url"><span><?php echo esc_html( $cat->name ); ?></span><input type="text" readonly class="large-text code" onclick="this.select()" value="<?php echo esc_attr( add_query_arg( 'cat', $cat->slug, $url ) ); ?>"></label>
							<?php endforeach; ?>
						</details>
						<?php endif; ?>
						<details <?php echo $fbu ? 'open' : ''; ?>>
							<summary>FeedBurner (opcional)<?php echo $fbu ? ': activo' : ''; ?></summary>
							<p class="description">Para pasar el feed por Google FeedBurner: en FeedBurner, crea un feed con la URL «Todo» de arriba como origen y pega aquí la dirección que te da. Al socio se le envía entonces la de FeedBurner. <strong>Atención: la dirección de FeedBurner es pública y no lleva token</strong>: cualquiera que la tenga puede leer el feed completo, y revocar el socio aquí no la desactiva (hay que borrar también el feed en FeedBurner).</p>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mt-fs-url">
								<?php $mt_fs_fb_id = 'mt-fs-fb-' . sanitize_key( $label ); ?>
								<?php wp_nonce_field( 'mt_fs_feedburner' ); ?>
								<input type="hidden" name="action" value="mt_fs_feedburner">
								<input type="hidden" name="label" value="<?php echo esc_attr( $label ); ?>">
								<label for="<?php echo esc_attr( $mt_fs_fb_id ); ?>">Dirección de FeedBurner</label>
								<input id="<?php echo esc_attr( $mt_fs_fb_id ); ?>" type="url" name="feedburner" class="large-text code" value="<?php echo esc_attr( $fbu ); ?>" placeholder="https://feeds.feedburner.com/mastertutoriales-<?php echo esc_attr( $label ); ?>" pattern="https?://feeds\.feedburner\.com/.+">
								<button class="button">Guardar</button>
							</form>
						</details>
					</td>
					<td>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('¿Revocar el acceso de este socio? Todas sus URL dejarán de funcionar.');">
							<?php wp_nonce_field( 'mt_fs_revoke' ); ?>
							<input type="hidden" name="action" value="mt_fs_revoke">
							<input type="hidden" name="huella" value="<?php echo esc_attr( $huella ); ?>">
							<button class="button button-link-delete">Revocar</button>
						</form>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>

		<h2>Añadir socio</h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'mt_fs_add' ); ?>
			<input type="hidden" name="action" value="mt_fs_add">
			<label for="mt-fs-label">Nombre del socio</label>
			<input id="mt-fs-label" type="text" name="label" placeholder="ej. inoreader" required pattern="[a-z0-9_-]+">
			<button class="button button-primary">Crear URL</button>
			<p class="description">Solo minúsculas, números y guiones. El nombre se usa también como utm_source en GA4.</p>
		</form>

		<h2>Qué se envía</h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'mt_fs_contenido' ); ?>
			<input type="hidden" name="action" value="mt_fs_contenido">
			<p>Cada artículo sigue a su categoría principal (la de Rank Math, o la primera). <strong>Completo</strong>: el artículo entero. <strong>Avance</strong>: la primera parte, cortada al final de una sección (nunca a mitad de una lista, una tabla o un paso), con el enlace a la guía completa y la lista de apartados que faltan. Los artículos cortos van siempre completos.</p>
			<table class="widefat striped" style="max-width:700px">
				<thead><tr><th>Categoría</th><th style="width:90px">Artículos</th><th style="width:200px">En el feed</th></tr></thead>
				<tbody>
				<?php foreach ( $cats as $cat ) : ?>
					<?php $modo = mt_fs_modo_categoria( $cat ); ?>
					<tr>
						<td><strong><?php echo esc_html( $cat->name ); ?></strong> <code><?php echo esc_html( $cat->slug ); ?></code></td>
						<td><?php echo (int) $cat->count; ?></td>
						<td>
							<label><input type="radio" name="modo[<?php echo (int) $cat->term_id; ?>]" value="completo" <?php checked( 'completo', $modo ); ?>> Completo</label>
							&nbsp;
							<label><input type="radio" name="modo[<?php echo (int) $cat->term_id; ?>]" value="avance" <?php checked( 'avance', $modo ); ?>> Avance</label>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p>
				<label for="mt-fs-pct"><strong>Tamaño del avance:</strong></label>
				<select id="mt-fs-pct" name="pct">
					<?php foreach ( array( 30, 40, 50, 60, 70 ) as $opcion ) : ?>
						<option value="<?php echo (int) $opcion; ?>" <?php selected( $pct, $opcion ); ?>>alrededor del <?php echo (int) $opcion; ?> %</option>
					<?php endforeach; ?>
				</select>
				<span class="description">del texto del artículo.</span>
			</p>
			<?php submit_button( 'Guardar', 'primary', 'submit', false ); ?>
		</form>

		<h2>Estadísticas</h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'mt_fs_estadisticas' ); ?>
			<input type="hidden" name="action" value="mt_fs_estadisticas">
			<p><label><input type="checkbox" name="contar" value="1" <?php checked( mt_fs_contador_activo() ); ?>> Contar cuántas veces cada socio descarga su feed</label></p>
			<p class="description">Solo se guardan números y fechas de los últimos <?php echo (int) MT_FS_DIAS; ?> días: nunca la IP, el navegador ni cookies. Solo cuentan las descargas con un token válido. Las lecturas dentro de la app del socio no se pueden contar; las visitas que llegan desde el feed se ven en GA4 (utm_source = nombre del socio, utm_medium = agregador).</p>
			<p><label><input type="checkbox" name="reiniciar" value="1"> Poner las estadísticas a cero</label></p>
			<?php submit_button( 'Guardar', 'secondary', 'submit', false ); ?>
		</form>

		<h2>Desinstalación</h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'mt_fs_settings' ); ?>
			<input type="hidden" name="action" value="mt_fs_settings">
			<label><input type="checkbox" name="borrar_datos" value="1" <?php checked( 1, (int) get_option( MT_FS_BORRAR, 0 ) ); ?>> Al eliminar el plugin, borrar todos sus datos</label>
			<p class="description">Se borran todos los tokens de los socios (sus URL dejan de funcionar para siempre) y los ajustes, y se regeneran las reglas de URL del sitio. Desactivar o actualizar el plugin no borra nada. Sin esta casilla, los tokens se conservan y, al reinstalar, las URL de los socios vuelven a funcionar.</p>
			<?php submit_button( 'Guardar' ); ?>
		</form>

		<?php mt_fs_seccion_json(); ?>
		<style>
			.mt-fs h2{margin-top:28px}
			.mt-fs-url{display:flex;align-items:center;gap:8px;margin:2px 0}
			.mt-fs-url span,.mt-fs-url label{flex:0 0 170px;color:#50575e;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
			.mt-fs details{margin-top:6px}
			.mt-fs summary{cursor:pointer;color:#2271b1;margin-bottom:4px}
			.mt-fs-stats{margin-top:6px;font-size:12px;line-height:1.6;color:#50575e}
		</style>
	</div>
	<?php
}

/* -------------------------------------------------------------------------
 * Marca de MasterTutoriales: logo y enlaces en la pantalla del plugin
 * y en la lista de plugins.
 * ---------------------------------------------------------------------- */
if ( ! function_exists( 'mt_fs_marca' ) ) {
	/**
	 * Cabecera con el logo de MT (icono del sitio), el nombre del plugin y los enlaces.
	 *
	 * @param string $plugin Nombre y versión del plugin.
	 */
	function mt_fs_marca( $plugin ) {
		$logo = get_site_icon_url( 80 );
		?>
		<div class="mt-marca">
			<?php if ( $logo ) : ?>
				<img class="mt-marca__logo" src="<?php echo esc_url( $logo ); ?>" width="40" height="40" alt="">
			<?php endif; ?>
			<div class="mt-marca__texto">
				<strong>MasterTutoriales</strong>
				<span><?php echo esc_html( $plugin ); ?></span>
			</div>
			<nav class="mt-marca__enlaces" aria-label="Enlaces de MasterTutoriales">
				<a href="https://mastertutoriales.com/" target="_blank" rel="noopener">mastertutoriales.com</a>
				<a href="https://github.com/MasterTutoriales/mt-plugins" target="_blank" rel="noopener">GitHub</a>
			</nav>
		</div>
		<style>
			.mt-marca{display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin:16px 0 8px;padding:12px 16px;background:#fff;border:1px solid #dcdcde;border-left:4px solid #EC0008;border-radius:4px;max-width:1100px;box-sizing:border-box}
			.mt-marca__logo{border-radius:8px;flex:0 0 auto}
			.mt-marca__texto{display:flex;flex-direction:column;line-height:1.3}
			.mt-marca__texto strong{font-size:15px}
			.mt-marca__texto span{color:#50575e}
			.mt-marca__enlaces{margin-left:auto;display:flex;gap:16px}
			.mt-marca__enlaces a{text-decoration:none;font-weight:600}
		</style>
		<?php
	}
}

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $enlaces ) {
		array_unshift( $enlaces, '<a href="' . esc_url( mt_fs_admin_url() ) . '">Ajustes</a>' );
		return $enlaces;
	}
);

add_filter(
	'plugin_row_meta',
	function ( $enlaces, $archivo ) {
		if ( plugin_basename( __FILE__ ) === $archivo ) {
			$enlaces[] = '<a href="https://mastertutoriales.com/" target="_blank" rel="noopener">MasterTutoriales</a>';
			$enlaces[] = '<a href="https://github.com/MasterTutoriales/mt-plugins" target="_blank" rel="noopener">GitHub</a>';
		}
		return $enlaces;
	},
	10,
	2
);

/* -------------------------------------------------------------------------
 * Exportar e importar los ajustes en un archivo JSON.
 * ---------------------------------------------------------------------- */

add_action( 'admin_post_mt_fs_exportar', 'mt_fs_exportar' );
add_action( 'admin_post_mt_fs_importar', 'mt_fs_importar' );

/** Descarga los ajustes del plugin como archivo JSON. */
function mt_fs_exportar() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'No autorizado', 403 );
	}
	check_admin_referer( 'mt_fs_exportar' );
	$datos = array(
		'plugin'    => 'mt-feed-socios',
		'version'   => MT_FS_VERSION,
		'exportado' => gmdate( 'c' ),
		'sitio'     => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
		'ajustes'   => mt_fs_ajustes_exportables(),
	);
	nocache_headers();
	header( 'Content-Type: application/json; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="mt-feed-socios-ajustes-' . gmdate( 'Y-m-d' ) . '.json"' );
	header( 'X-Content-Type-Options: nosniff' );
	echo wp_json_encode( $datos, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON descargado como archivo adjunto.
	exit;
}

/** Lee un archivo JSON exportado por este plugin y aplica sus ajustes (siempre saneados). */
function mt_fs_importar() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'No autorizado', 403 );
	}
	check_admin_referer( 'mt_fs_importar' );
	$error   = '';
	$archivo = isset( $_FILES['mt_fs_archivo'] ) && is_array( $_FILES['mt_fs_archivo'] ) ? $_FILES['mt_fs_archivo'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Solo se lee el archivo temporal; su contenido se valida abajo.
	$tmp     = isset( $archivo['tmp_name'] ) ? (string) $archivo['tmp_name'] : '';

	if ( '' === $tmp || ! isset( $archivo['error'] ) || UPLOAD_ERR_OK !== (int) $archivo['error'] || ! is_uploaded_file( $tmp ) ) {
		$error = 'No se ha recibido ningún archivo.';
	} elseif ( (int) $archivo['size'] > 1048576 ) {
		$error = 'El archivo es demasiado grande (máximo 1 MB).';
	} else {
		$json = json_decode( (string) file_get_contents( $tmp ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Archivo temporal de la subida.
		if ( ! is_array( $json ) || ! isset( $json['plugin'], $json['ajustes'] ) || ! is_array( $json['ajustes'] ) ) {
			$error = 'El archivo no es una exportación válida de MT Feed Socios.';
		} elseif ( 'mt-feed-socios' !== $json['plugin'] ) {
			$error = 'Este archivo es de otro plugin (' . sanitize_key( (string) $json['plugin'] ) . '), no de MT Feed Socios.';
		} else {
			$error = (string) mt_fs_ajustes_importar( $json['ajustes'] );
		}
	}

	set_transient(
		'mt_fs_json_aviso_' . get_current_user_id(),
		'' === $error ? array( 'success', 'Ajustes importados. Revísalos antes de seguir.' ) : array( 'error', $error ),
		120
	);
	wp_safe_redirect( admin_url( 'options-general.php?page=mt-feed-socios' ) . '#mt_fs-json' );
	exit;
}

/** Sección «Exportar e importar ajustes» de la pantalla de ajustes (fuera de otros formularios). */
function mt_fs_seccion_json() {
	$aviso = get_transient( 'mt_fs_json_aviso_' . get_current_user_id() );
	delete_transient( 'mt_fs_json_aviso_' . get_current_user_id() );
	?>
	<h2 class="title" id="mt_fs-json">Exportar e importar ajustes</h2>
	<?php if ( is_array( $aviso ) && 2 === count( $aviso ) ) : ?>
		<div class="notice notice-<?php echo 'success' === $aviso[0] ? 'success' : 'error'; ?> inline"><p><?php echo esc_html( $aviso[1] ); ?></p></div>
	<?php endif; ?>
	<p>Guarda una copia de los ajustes en un archivo <code>.json</code> o cárgala en otro sitio. <strong>Los socios, sus URL privadas, las direcciones de FeedBurner y las estadísticas no se exportan nunca:</strong> en otro sitio hay que crear los socios de nuevo.</p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-right:16px">
		<?php wp_nonce_field( 'mt_fs_exportar' ); ?>
		<input type="hidden" name="action" value="mt_fs_exportar">
		<button type="submit" class="button">Descargar ajustes (.json)</button>
	</form>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" style="display:inline-block" onsubmit="return confirm('Los ajustes actuales se sustituirán por los del archivo. ¿Seguir?');">
		<?php wp_nonce_field( 'mt_fs_importar' ); ?>
		<input type="hidden" name="action" value="mt_fs_importar">
		<label for="mt_fs-archivo" class="screen-reader-text">Archivo de ajustes</label>
		<input id="mt_fs-archivo" type="file" name="mt_fs_archivo" accept=".json,application/json" required>
		<button type="submit" class="button">Importar</button>
	</form>
	<p class="description">Solo se aceptan archivos exportados por MT Feed Socios (máximo 1 MB). Todo se vuelve a validar al importar, como si lo guardaras a mano.</p>
	<?php
}

/** Ajustes que se exportan: completo/avance por categoría (por slug), tamaño del avance y casilla de desinstalación. Nunca los tokens. */
function mt_fs_ajustes_exportables() {
	$modos = array();
	foreach ( get_categories( array( 'hide_empty' => false ) ) as $cat ) {
		$modos[ $cat->slug ] = mt_fs_modo_categoria( $cat );
	}
	return array(
		'modos'        => $modos,
		'avance_pct'   => mt_fs_avance_pct(),
		'contador'     => mt_fs_contador_activo() ? 1 : 0,
		'borrar_datos' => (int) get_option( MT_FS_BORRAR, 0 ),
	);
}

/**
 * Aplica los ajustes importados. Las categorías se buscan por slug; las que no existen se ignoran.
 * Los tokens de los socios nunca se tocan.
 *
 * @param array $datos Ajustes del archivo.
 * @return string Error o ''.
 */
function mt_fs_ajustes_importar( $datos ) {
	$modos = get_option( MT_FS_MODOS, array() );
	$modos = is_array( $modos ) ? $modos : array();
	foreach ( isset( $datos['modos'] ) && is_array( $datos['modos'] ) ? $datos['modos'] : array() as $slug => $modo ) {
		$term = get_category_by_slug( sanitize_title( (string) $slug ) );
		$modo = is_scalar( $modo ) ? sanitize_key( (string) $modo ) : '';
		if ( $term && in_array( $modo, array( 'completo', 'avance' ), true ) ) {
			$modos[ (int) $term->term_id ] = $modo;
		}
	}
	update_option( MT_FS_MODOS, $modos, false );
	if ( isset( $datos['avance_pct'] ) ) {
		update_option( MT_FS_PCT, max( 30, min( 70, absint( $datos['avance_pct'] ) ) ), false );
	}
	if ( isset( $datos['contador'] ) ) {
		update_option( MT_FS_CONTAR, empty( $datos['contador'] ) ? 0 : 1, false );
	}
	if ( isset( $datos['borrar_datos'] ) ) {
		update_option( MT_FS_BORRAR, empty( $datos['borrar_datos'] ) ? 0 : 1, false );
	}
	return '';
}
