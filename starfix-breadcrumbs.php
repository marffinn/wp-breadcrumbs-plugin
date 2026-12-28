<?php
/**
 * Plugin Name:       Starfix Breadcrumbs
 * Plugin URI:        https://starfix.eu
 * Description:       Minimal, text-only WordPress breadcrumbs. No icons or graphics: a plain text trail with full hierarchy support, Schema.org markup, shortcodes, developer hooks and admin settings.
 * Version:           2.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Starfix / Custom
 * Author URI:        https://starfix.eu
 * License:           GPL-2.0-or-later
 * Text Domain:       starfix-breadcrumbs
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SFB_VERSION', '3.0.0' );
define( 'SFB_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SFB_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'SFB_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Main plugin class
 */
final class Starfix_Breadcrumbs {

	/** @var Starfix_Breadcrumbs */
	private static $instance = null;

	/** @var array Default settings */
	private $defaults = array(
		'home_text'       => 'Home',
		'separator'       => '›',
		'show_home'       => 1,
		'show_current'    => 1,
		'show_on_front'   => 0,
		'link_current'    => 0,
		'schema'          => 1,
		'max_length'      => 40,
		'text_color'      => '#1f2d38',
		'link_color'      => '#4a5d6b',
		'hover_color'     => '#e31e24',
		'separator_color' => '#8a97a3',
		'font_size'       => 0,
		'custom_css'      => '',
		'sticky'          => 0,
		'layout'          => 'plain',
		'background_color'=> '#ffffff',
		'border_color'    => '#dce4e9',
		'border_width'    => 0,
		'border_radius'   => 0,
		'padding_x'       => 0,
		'padding_y'       => 0,
		'max_width'       => 1240,
		'alignment'       => 'left',
		'font_weight'     => 400,
		'line_height'     => 1.5,
		'margin_top'      => 12,
		'margin_bottom'   => 18,
		'uppercase'       => 0,
		'separator_spacing'=> 8,
		'mobile_scroll'   => 0,
	);

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->includes();
		$this->hooks();
	}

	private function includes() {
		require_once SFB_PLUGIN_DIR . 'includes/class-sfb-renderer.php';
		require_once SFB_PLUGIN_DIR . 'includes/class-sfb-admin.php';
	}

	private function hooks() {
		add_action( 'init', array( $this, 'load_textdomain' ) );
		add_action( 'init', array( $this, 'maybe_upgrade' ), 5 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_shortcode( 'starfix_breadcrumbs', array( $this, 'shortcode' ) );
		add_shortcode( 'supernova_breadcrumbs', array( $this, 'shortcode' ) ); // alias
		add_shortcode( 'sfb', array( $this, 'shortcode' ) );                  // short alias

		// Optional auto-display filters (theme can use)
		add_filter( 'starfix_breadcrumbs', array( $this, 'render' ) );
	}

	/**
	 * One-time migration to the text-only 2.0 settings.
	 *
	 * Removes the style keys that belonged to the old glass/pill design.
	 * Text, color and display choices are kept.
	 */
	public function maybe_upgrade() {
		if ( SFB_VERSION === get_option( 'sfb_version' ) ) {
			return;
		}

		$settings = get_option( 'sfb_settings' );
		if ( is_array( $settings ) ) {
			$legacy = array( 'primary_color', 'bg_color', 'padding', 'show_title' );
			foreach ( $legacy as $key ) {
				unset( $settings[ $key ] );
			}
			update_option( 'sfb_settings', $settings );
		}

		if ( is_array( $settings ) ) { $settings['sticky'] = 0; update_option( 'sfb_settings', $settings ); }
		update_option( 'sfb_version', SFB_VERSION );
	}

	public function load_textdomain() {
		load_plugin_textdomain( 'starfix-breadcrumbs', false, dirname( SFB_PLUGIN_BASENAME ) . '/languages' );
	}

	/**
	 * Default settings.
	 */
	public function get_defaults() {
		return $this->defaults;
	}

	/**
	 * Get merged settings.
	 */
	public function get_settings() {
		$saved    = get_option( 'sfb_settings', array() );
		$saved    = is_array( $saved ) ? $saved : array();
		$settings = wp_parse_args( $saved, $this->defaults );

		return apply_filters( 'sfb_settings', $settings, $saved );
	}

	/**
	 * Get sticky setting.
	 */
	public function get_sticky() {
		$settings = $this->get_settings();
		return ! empty( $settings['sticky'] );
	}

	/**
	 * Enqueue frontend CSS.
	 */
	public function enqueue_assets() {
		wp_enqueue_style(
			'sfb-breadcrumbs',
			SFB_PLUGIN_URL . 'assets/css/breadcrumbs.css',
			array(),
			SFB_VERSION
		);

		$settings = $this->get_settings();

		$custom_css = $this->generate_dynamic_css( $settings );
		if ( ! empty( $settings['custom_css'] ) ) {
			$custom_css .= "\n" . wp_strip_all_tags( $settings['custom_css'] );
		}

		if ( '' !== trim( $custom_css ) ) {
			wp_add_inline_style( 'sfb-breadcrumbs', $custom_css );
		}
	}

	/**
	 * Generate CSS custom properties from settings, scoped to the breadcrumbs wrapper.
	 */
	private function generate_dynamic_css( $settings ) {
		$colors = array( 'text_color' => '--sfb-text', 'link_color' => '--sfb-link', 'hover_color' => '--sfb-hover', 'separator_color' => '--sfb-sep', 'background_color' => '--sfb-bg', 'border_color' => '--sfb-border' );
		$vars = array();
		foreach ( $colors as $key => $variable ) { $color = isset( $settings[ $key ] ) ? sanitize_hex_color( $settings[ $key ] ) : ''; if ( $color ) { $vars[] = $variable . ': ' . $color . ';'; } }
		$numeric = array( 'font_size' => '--sfb-font-size', 'border_width' => '--sfb-border-width', 'border_radius' => '--sfb-radius', 'padding_x' => '--sfb-padding-x', 'padding_y' => '--sfb-padding-y', 'max_width' => '--sfb-max-width', 'margin_top' => '--sfb-margin-top', 'margin_bottom' => '--sfb-margin-bottom', 'separator_spacing' => '--sfb-separator-spacing' );
		foreach ( $numeric as $key => $variable ) { $value = isset( $settings[ $key ] ) ? absint( $settings[ $key ] ) : 0; if ( 'font_size' !== $key || $value > 0 ) { $vars[] = $variable . ': ' . $value . 'px;'; } }
		$weight = isset( $settings['font_weight'] ) ? absint( $settings['font_weight'] ) : 400; $vars[] = '--sfb-font-weight: ' . max( 300, min( 800, $weight ) ) . ';';
		$line = isset( $settings['line_height'] ) ? (float) $settings['line_height'] : 1.5; $vars[] = '--sfb-line-height: ' . max( 1, min( 2.5, $line ) ) . ';';
		$align = isset( $settings['alignment'] ) && in_array( $settings['alignment'], array( 'left', 'center', 'right' ), true ) ? $settings['alignment'] : 'left';
		$layout = isset( $settings['layout'] ) && in_array( $settings['layout'], array( 'plain', 'pill', 'bar', 'boxed' ), true ) ? $settings['layout'] : 'plain';
		$css = ".sfb-breadcrumbs {\n\t" . implode( "\n\t", $vars ) . "\n\ttext-align: " . $align . ";\n}\n";
		$css .= ".sfb-breadcrumbs[data-layout=\"" . $layout . "\"] { --sfb-layout: 1; }\n";
		if ( ! empty( $settings['uppercase'] ) ) { $css .= ".sfb-breadcrumbs { text-transform: uppercase; }\n"; }
		if ( ! empty( $settings['mobile_scroll'] ) ) { $css .= "@media(max-width:600px){.sfb-breadcrumbs .sfb-list{flex-wrap:nowrap;overflow-x:auto;white-space:nowrap;padding-bottom:4px}}\n"; }
		return $css;
	}

	/**
	 * Shortcode callback.
	 *
	 * Usage examples:
	 * [starfix_breadcrumbs]
	 * [starfix_breadcrumbs separator="/" home_text="Start"]
	 * [supernova_breadcrumbs show_current="0"]
	 * [sfb link_current="1" class="my-breadcrumbs"]
	 */
	public function shortcode( $atts = array() ) {
		$settings = $this->get_settings();

		// Determine if sticky was explicitly set in the shortcode.
		// WordPress passes shortcode attributes as the $atts parameter.
		// We check directly rather than relying on shortcode_atts which filters
		// out keys not in its defaults array.
		$sticky_explicit = ! empty( $atts['sticky'] );

		// If sticky was not explicitly set in the shortcode, use the saved admin option
		if ( ! $sticky_explicit ) {
			$atts['sticky'] = $this->get_sticky() ? '1' : '';
		}

		return $this->render( $atts );
	}

	/**
	 * Render breadcrumbs HTML.
	 */
	public function render( $args = array() ) {
		$renderer = new SFB_Renderer( $this->get_settings(), is_array( $args ) ? $args : array() );
		return $renderer->output();
	}
}

/**
 * Bootstrap
 */
function sfb() {
	return Starfix_Breadcrumbs::instance();
}
sfb();

/**
 * Activation: set defaults
 */
register_activation_hook( __FILE__, function () {
	if ( false === get_option( 'sfb_settings' ) ) {
		update_option( 'sfb_settings', Starfix_Breadcrumbs::instance()->get_defaults() );
	}
	update_option( 'sfb_version', SFB_VERSION );
} );
