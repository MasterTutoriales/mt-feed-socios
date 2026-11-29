<?php
/**
 * Desinstalación de MT Feed Socios.
 *
 * Solo borra los datos si en Ajustes › MT Feed Socios › Desinstalación
 * está marcada la casilla «Al eliminar el plugin, borrar todos sus datos».
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( empty( get_option( 'mt_feed_socios_borrar_datos', 0 ) ) ) {
	return;
}

delete_option( 'mt_feed_socios_tokens' );
delete_option( 'mt_feed_socios_borrar_datos' );

// Las reglas de URL guardadas incluyen /feed/mt-socios/: WordPress las regenera sin el feed.
delete_option( 'rewrite_rules' );
