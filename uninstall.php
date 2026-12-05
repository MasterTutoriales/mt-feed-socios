<?php
// SPDX-FileCopyrightText: 2026 Angel I. Matos Rivas <https://mastertutoriales.com>
// SPDX-License-Identifier: GPL-3.0-or-later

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
delete_option( 'mt_feed_socios_modos' );
delete_option( 'mt_feed_socios_avance_pct' );
delete_option( 'mt_feed_socios_contador' );
delete_option( 'mt_feed_socios_stats' );
delete_option( 'mt_feed_socios_feedburner' );
delete_option( 'mt_feed_socios_borrar_datos' );

// Las reglas de URL guardadas incluyen /feed/mt-socios/: WordPress las regenera sin el feed.
delete_option( 'rewrite_rules' );
