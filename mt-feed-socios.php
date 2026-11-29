<?php
/**
 * Plugin Name:       MT Feed Socios
 * Plugin URI:        https://github.com/MasterTutoriales/mt-feed-socios
 * Description:       Feed RSS privado con el texto completo para agregadores autorizados (Squid, etc.). Cada socio tiene su propio token; sin un token válido el feed responde 404. El feed público sigue mostrando solo el extracto.
 * Version:           1.2.2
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

const MT_FS_OPTION = 'mt_feed_socios_tokens'; // [ token => etiqueta ]
const MT_FS_FEED   = 'mt-socios';
const MT_FS_BORRAR = 'mt_feed_socios_borrar_datos'; // 1 = borrar todo al eliminar el plugin (uninstall.php).

/* -------------------------------------------------------------------------
 * Activación: primer socio (squid) y reglas de reescritura.
 * ---------------------------------------------------------------------- */
register_activation_hook(
	__FILE__,
	function () {
		$tokens = get_option( MT_FS_OPTION );
		if ( ! is_array( $tokens ) || empty( $tokens ) ) {
			update_option( MT_FS_OPTION, array( mt_fs_new_token() => 'squid' ), false );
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

function mt_fs_tokens() {
	$tokens = get_option( MT_FS_OPTION, array() );
	return is_array( $tokens ) ? $tokens : array();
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
	foreach ( mt_fs_tokens() as $token => $label ) {
		if ( hash_equals( (string) $token, $given ) ) {
			return (string) $label;
		}
	}
	return false;
}

/** Quita anuncios y scripts del contenido del feed. */
function mt_fs_clean_html( $html ) {
	if ( '' === trim( $html ) || ! class_exists( 'DOMDocument' ) ) {
		return preg_replace( '#<script\b[^>]*>.*?</script>#is', '', $html );
	}
	$doc  = new DOMDocument();
	$prev = libxml_use_internal_errors( true );
	$doc->loadHTML( '<?xml encoding="utf-8"?><div id="mtfs-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
	libxml_clear_errors();
	libxml_use_internal_errors( $prev );

	$xpath  = new DOMXPath( $doc );
	$remove = $xpath->query(
		'//script | //noscript | //style | //ins[contains(concat(" ", normalize-space(@class), " "), " adsbygoogle ")]'
		. ' | //*[contains(concat(" ", normalize-space(@class), " "), " mt-anuncio ")]'
		. ' | //*[contains(@class, "sharedaddy") or contains(@class, "jp-relatedposts") or contains(@class, "wordads")]'
	);
	foreach ( iterator_to_array( $remove ) as $node ) {
		if ( $node->parentNode ) {
			$node->parentNode->removeChild( $node );
		}
	}

	$root = $doc->getElementById( 'mtfs-root' );
	$out  = '';
	if ( $root ) {
		foreach ( $root->childNodes as $child ) {
			$out .= $doc->saveHTML( $child );
		}
	}
	return $out;
}

function mt_fs_cdata( $text ) {
	return '<![CDATA[' . str_replace( ']]>', ']]]]><![CDATA[>', $text ) . ']]>';
}

/* -------------------------------------------------------------------------
 * Feed.
 * ---------------------------------------------------------------------- */
function mt_fs_render() {
	$label = mt_fs_label_for_request();

	if ( false === $label ) {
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

	header( 'Content-Type: application/rss+xml; charset=UTF-8', true );
	header( 'X-Robots-Tag: noindex, nofollow, noarchive', true );
	header( 'Cache-Control: private, max-age=300', true );
	header( 'X-Content-Type-Options: nosniff', true );

	$utm = array(
		'utm_source'   => sanitize_key( $label ),
		'utm_medium'   => 'agregador',
		'utm_campaign' => 'feed-socios',
	);

	$query = new WP_Query(
		array(
			'post_type'           => 'post',
			'post_status'         => 'publish',
			'posts_per_page'      => 30,
			'ignore_sticky_posts' => true,
			'has_password'        => false,
			'no_found_rows'       => true,
		)
	);

	$year    = gmdate( 'Y' );
	$icon    = get_site_icon_url( 512 );
	$updated = $query->have_posts() ? get_post_modified_time( 'r', true, $query->posts[0] ) : gmdate( 'r' );

	echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
	?>
<rss version="2.0" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:media="http://search.yahoo.com/mrss/">
<channel>
	<title><?php echo esc_html( get_bloginfo( 'name' ) ); ?></title>
	<link><?php echo esc_url( add_query_arg( $utm, home_url( '/' ) ) ); ?></link>
	<description><?php echo esc_html( get_bloginfo( 'description' ) ); ?></description>
	<language>es</language>
	<lastBuildDate><?php echo esc_html( $updated ); ?></lastBuildDate>
	<copyright>© <?php echo esc_html( $year ); ?> MasterTutoriales. Textos: CC BY-NC-ND 4.0. Imágenes: todos los derechos reservados.</copyright>
	<?php if ( $icon ) : ?>
	<image>
		<url><?php echo esc_url( $icon ); ?></url>
		<title><?php echo esc_html( get_bloginfo( 'name' ) ); ?></title>
		<link><?php echo esc_url( home_url( '/' ) ); ?></link>
	</image>
	<?php endif; ?>
	<?php
	while ( $query->have_posts() ) :
		$query->the_post();
		$permalink = get_permalink();
		$link      = add_query_arg( $utm, $permalink );
		$content   = apply_filters( 'the_content', get_the_content() );
		$content   = mt_fs_clean_html( $content );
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
 * Ajustes → Feed socios (solo administradores).
 * ---------------------------------------------------------------------- */
add_action(
	'admin_menu',
	function () {
		add_options_page( 'MT Feed Socios', 'MT Feed Socios', 'manage_options', 'mt-feed-socios', 'mt_fs_admin_page' );
	}
);

add_action( 'admin_post_mt_fs_add', 'mt_fs_handle_add' );
function mt_fs_handle_add() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'No autorizado' );
	}
	check_admin_referer( 'mt_fs_add' );
	$label = isset( $_POST['label'] ) ? sanitize_key( wp_unslash( $_POST['label'] ) ) : '';
	if ( '' !== $label ) {
		$tokens                      = mt_fs_tokens();
		$tokens[ mt_fs_new_token() ] = $label;
		update_option( MT_FS_OPTION, $tokens, false );
	}
	wp_safe_redirect( admin_url( 'options-general.php?page=mt-feed-socios' ) );
	exit;
}

add_action( 'admin_post_mt_fs_revoke', 'mt_fs_handle_revoke' );
function mt_fs_handle_revoke() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'No autorizado' );
	}
	check_admin_referer( 'mt_fs_revoke' );
	$token  = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
	$tokens = mt_fs_tokens();
	unset( $tokens[ $token ] );
	update_option( MT_FS_OPTION, $tokens, false );
	wp_safe_redirect( admin_url( 'options-general.php?page=mt-feed-socios' ) );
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
	wp_safe_redirect( admin_url( 'options-general.php?page=mt-feed-socios&mt-fs-guardado=1' ) );
	exit;
}

function mt_fs_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$base = home_url( '/feed/' . MT_FS_FEED . '/' );
	?>
	<div class="wrap">
		<?php mt_fs_marca( 'MT Feed Socios 1.2.2' ); ?>
		<h1>MT Feed Socios</h1>
		<?php if ( isset( $_GET['mt-fs-guardado'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<div class="notice notice-success is-dismissible"><p>Ajustes guardados.</p></div>
		<?php endif; ?>
		<p>Feed RSS con el texto completo, solo para agregadores autorizados. Cada socio tiene su propia URL; si la revocas, deja de funcionar al momento. Sin token válido, el feed responde 404. No compartas estas URL en público.</p>
		<table class="widefat striped" style="max-width:1100px">
			<thead><tr><th>Socio</th><th>URL del feed</th><th></th></tr></thead>
			<tbody>
			<?php if ( ! mt_fs_tokens() ) : ?>
				<tr><td colspan="3">Todavía no hay socios.</td></tr>
			<?php endif; ?>
			<?php foreach ( mt_fs_tokens() as $token => $label ) : ?>
				<?php $mt_fs_id = 'mt-fs-url-' . sanitize_key( $label ) . '-' . substr( hash( 'sha256', (string) $token ), 0, 8 ); ?>
				<tr>
					<td><strong><?php echo esc_html( $label ); ?></strong></td>
					<td>
						<label for="<?php echo esc_attr( $mt_fs_id ); ?>" class="screen-reader-text">URL del feed de <?php echo esc_html( $label ); ?></label>
						<input id="<?php echo esc_attr( $mt_fs_id ); ?>" type="text" readonly class="large-text code" onclick="this.select()" value="<?php echo esc_attr( add_query_arg( 'token', $token, $base ) ); ?>">
					</td>
					<td>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('¿Revocar el acceso de este socio?');">
							<?php wp_nonce_field( 'mt_fs_revoke' ); ?>
							<input type="hidden" name="action" value="mt_fs_revoke">
							<input type="hidden" name="token" value="<?php echo esc_attr( $token ); ?>">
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
		<h2>Desinstalación</h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'mt_fs_settings' ); ?>
			<input type="hidden" name="action" value="mt_fs_settings">
			<label><input type="checkbox" name="borrar_datos" value="1" <?php checked( 1, (int) get_option( MT_FS_BORRAR, 0 ) ); ?>> Al eliminar el plugin, borrar todos sus datos</label>
			<p class="description">Se borran todos los tokens de los socios (sus URL dejan de funcionar para siempre) y este ajuste, y se regeneran las reglas de URL del sitio. Desactivar o actualizar el plugin no borra nada. Sin esta casilla, los tokens se conservan y, al reinstalar, las URL de los socios vuelven a funcionar.</p>
			<?php submit_button( 'Guardar' ); ?>
		</form>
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
				<a href="https://github.com/MasterTutoriales/mt-feed-socios" target="_blank" rel="noopener">GitHub</a>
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
	'plugin_row_meta',
	function ( $enlaces, $archivo ) {
		if ( plugin_basename( __FILE__ ) === $archivo ) {
			$enlaces[] = '<a href="https://mastertutoriales.com/" target="_blank" rel="noopener">MasterTutoriales</a>';
			$enlaces[] = '<a href="https://github.com/MasterTutoriales/mt-feed-socios" target="_blank" rel="noopener">GitHub</a>';
		}
		return $enlaces;
	},
	10,
	2
);
