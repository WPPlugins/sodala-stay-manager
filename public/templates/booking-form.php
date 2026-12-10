<?php
/**
 * Reservierungsseite: selectable Kalender + Buchungsformular via Sodastma_Form_Template.
 * Erwartet: $resources (Array, mindestens eine Ressource), optional $layout, $show_description.
 *
 * @package Sodastma
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$sodastma_theme_attr            = isset( $theme ) ? $theme : 'light';
$sodastma_layout_attr           = isset( $layout ) ? $layout : 'tabs';
$sodastma_show_description_attr = ! empty( $show_description );
$sodastma_show_price_attr       = ! isset( $show_price ) || (bool) $show_price;
$sodastma_months_attr           = isset( $months_attr ) ? $months_attr : null;
$sodastma_width_attr            = isset( $width_attr ) ? $width_attr : null;
$sodastma_legend_attr           = isset( $legend_attr ) ? $legend_attr : null;

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Output is safely assembled by Sodastma_Form_Template::render() with stored template filtered through an HTML allowlist (wp_kses).
echo Sodastma_Form_Template::render( $resources, $sodastma_theme_attr, $sodastma_layout_attr, $sodastma_show_description_attr, $sodastma_show_price_attr, $sodastma_months_attr, $sodastma_width_attr, $sodastma_legend_attr );
