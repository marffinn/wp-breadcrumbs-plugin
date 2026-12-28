<?php
/** Starfix Breadcrumbs dashboard. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

class SFB_Admin {
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_assets' ) );
		add_filter( 'plugin_action_links_' . SFB_PLUGIN_BASENAME, array( $this, 'action_links' ) );
	}
	public function add_menu() { add_menu_page( 'Starfix Breadcrumbs', 'Breadcrumbs', 'manage_options', 'sfb-settings', array( $this, 'render_page' ), 'dashicons-editor-ul', 58 ); }
	public function action_links( $links ) { array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=sfb-settings' ) ) . '">Settings</a>' ); return $links; }
	private function field( $id, $label, $type, $section, $description = '' ) {
		add_settings_field( 'sfb_' . $id, $label, array( $this, 'render_field' ), 'sfb-settings', $section, array( 'id' => $id, 'type' => $type, 'description' => $description ) );
	}
	public function register_settings() {
		register_setting( 'sfb_settings_group', 'sfb_settings', array( $this, 'sanitize' ) );
		$sections = array( 'content' => 'Breadcrumb content', 'display' => 'Display behaviour', 'appearance' => 'Appearance and layout', 'spacing' => 'Spacing and dimensions', 'advanced' => 'Advanced' );
		foreach ( $sections as $id => $title ) { add_settings_section( 'sfb_' . $id, $title, '__return_false', 'sfb-settings' ); }
		$this->field( 'home_text', 'Home label', 'text', 'sfb_content', 'Text used for the first breadcrumb.' );
		$this->field( 'separator', 'Separator character', 'text', 'sfb_content', 'Examples: ›, /, →, » or |.' );
		foreach ( array( 'show_home' => 'Show Home link', 'show_current' => 'Show current page', 'show_on_front' => 'Show on homepage', 'link_current' => 'Make current page clickable', 'schema' => 'Output Schema.org BreadcrumbList data' ) as $id => $label ) { $this->field( $id, $label, 'checkbox', 'sfb_display' ); }
		$this->field( 'max_length', 'Maximum title length', 'number', 'sfb_display', '0 means unlimited.' );
		$this->field( 'layout', 'Visual style', 'select', 'sfb_appearance', 'Choose a clean text trail, pill, full-width bar or bordered box.' );
		foreach ( array( 'text_color' => 'Current page colour', 'link_color' => 'Link colour', 'hover_color' => 'Hover colour', 'separator_color' => 'Separator colour', 'background_color' => 'Background colour', 'border_color' => 'Border colour' ) as $id => $label ) { $this->field( $id, $label, 'color', 'sfb_appearance' ); }
		$this->field( 'font_size', 'Font size (px)', 'number', 'sfb_appearance', '0 inherits the theme font size.' );
		$this->field( 'font_weight', 'Font weight', 'select', 'sfb_appearance' );
		$this->field( 'line_height', 'Line height', 'select', 'sfb_appearance' );
		$this->field( 'alignment', 'Text alignment', 'select', 'sfb_appearance' );
		$this->field( 'uppercase', 'Uppercase labels', 'checkbox', 'sfb_appearance' );
		foreach ( array( 'max_width' => 'Maximum width (px)', 'padding_x' => 'Horizontal padding (px)', 'padding_y' => 'Vertical padding (px)', 'border_width' => 'Border thickness (px)', 'border_radius' => 'Corner radius (px)', 'separator_spacing' => 'Separator spacing (px)', 'margin_top' => 'Top margin (px)', 'margin_bottom' => 'Bottom margin (px)' ) as $id => $label ) { $this->field( $id, $label, 'number', 'sfb_spacing' ); }
		$this->field( 'mobile_scroll', 'Allow horizontal scrolling on small screens', 'checkbox', 'sfb_spacing', 'Useful for long breadcrumb trails on mobile.' );
		$this->field( 'custom_css', 'Custom CSS', 'textarea', 'sfb_advanced', 'Optional CSS. Keep selectors scoped to .sfb-breadcrumbs.' );
	}
	public function sanitize( $input ) {
		$defaults = sfb()->get_defaults(); $input = is_array( $input ) ? $input : array(); $out = $defaults;
		$checks = array( 'show_home','show_current','show_on_front','link_current','schema','uppercase','mobile_scroll' );
		foreach ( $checks as $key ) { $out[$key] = empty( $input[$key] ) ? 0 : 1; }
		$texts = array( 'home_text','separator' ); foreach ( $texts as $key ) { $out[$key] = isset($input[$key]) ? sanitize_text_field($input[$key]) : $defaults[$key]; }
		$colors = array( 'text_color','link_color','hover_color','separator_color','background_color','border_color' ); foreach ( $colors as $key ) { $out[$key] = isset($input[$key]) ? ( sanitize_hex_color($input[$key]) ?: $defaults[$key] ) : $defaults[$key]; }
		$numbers = array( 'max_length','font_size','border_width','border_radius','padding_x','padding_y','max_width','margin_top','margin_bottom','separator_spacing' ); foreach ( $numbers as $key ) { $out[$key] = isset($input[$key]) ? min( 3000, absint($input[$key]) ) : $defaults[$key]; }
		$out['font_weight'] = isset($input['font_weight']) ? min(800,max(300,absint($input['font_weight']))) : 400;
		$out['line_height'] = isset($input['line_height']) ? (string) min(2.5,max(1,(float)$input['line_height'])) : '1.5';
		$out['layout'] = isset($input['layout']) && in_array($input['layout'],array('plain','pill','bar','boxed'),true) ? $input['layout'] : 'plain';
		$out['alignment'] = isset($input['alignment']) && in_array($input['alignment'],array('left','center','right'),true) ? $input['alignment'] : 'left';
		$out['custom_css'] = isset($input['custom_css']) ? wp_strip_all_tags((string)$input['custom_css']) : '';
		$out['sticky'] = 0; // Sticky breadcrumbs previously overlaid the site navigation.
		return $out;
	}
	public function render_field( $args ) {
		$s = sfb()->get_settings(); $id = $args['id']; $type = $args['type']; $v = isset($s[$id]) ? $s[$id] : ''; $name = 'sfb_settings[' . esc_attr($id) . ']'; $field_id = 'sfb_' . esc_attr($id);
		if ( 'checkbox' === $type ) { printf('<label class="sfb-toggle"><input type="checkbox" id="%s" name="%s" value="1" %s><span>Enabled</span></label>', $field_id, $name, checked($v,1,false)); }
		elseif ( 'color' === $type ) { printf('<input type="text" class="sfb-color-picker" id="%s" name="%s" value="%s">', $field_id,$name,esc_attr($v)); }
		elseif ( 'textarea' === $type ) { printf('<textarea class="large-text code" rows="7" id="%s" name="%s">%s</textarea>', $field_id,$name,esc_textarea($v)); }
		elseif ( 'text' === $type ) { printf('<input type="text" class="regular-text" id="%s" name="%s" value="%s">', $field_id,$name,esc_attr((string) $v)); }
		elseif ( 'select' === $type ) {
			$options = array();
			if ('layout' === $id) $options = array('plain'=>'Minimal text','pill'=>'Rounded pill','bar'=>'Full-width bar','boxed'=>'Bordered box');
			if ('font_weight' === $id) $options = array('300'=>'Light','400'=>'Regular','500'=>'Medium','600'=>'Semi-bold','700'=>'Bold','800'=>'Extra bold');
			if ('line_height' === $id) $options = array('1.2'=>'Compact','1.5'=>'Normal','1.8'=>'Relaxed','2'=>'Wide');
			if ('alignment' === $id) $options = array('left'=>'Left','center'=>'Center','right'=>'Right');
			printf('<select id="%s" name="%s">',$field_id,$name); foreach($options as $key=>$label) printf('<option value="%s" %s>%s</option>',esc_attr($key),selected((string)$v,(string)$key,false),esc_html($label)); echo '</select>';
		} else { printf('<input type="number" min="0" max="3000" class="small-text" id="%s" name="%s" value="%s">',$field_id,$name,esc_attr($v)); }
		if ( ! empty($args['description']) ) echo '<p class="description">' . esc_html($args['description']) . '</p>';
	}
	public function admin_assets( $hook ) {
		if ( 'toplevel_page_sfb-settings' !== $hook ) return;
		wp_enqueue_style('wp-color-picker'); wp_enqueue_script('wp-color-picker');
		wp_add_inline_script('wp-color-picker','jQuery(function($){$(".sfb-color-picker").wpColorPicker();});');
		$css = '.sfb-dashboard{max-width:1180px}.sfb-hero{background:#172633;color:#fff;padding:26px 30px;border-radius:12px;margin:18px 0 22px;border-bottom:4px solid #d9473f}.sfb-hero h1{color:#fff;margin:0 0 6px;font-size:25px}.sfb-hero p{margin:0;color:#d7e0e6}.sfb-panel{background:#fff;border:1px solid #dce3e8;border-radius:10px;padding:20px 24px;margin:0 0 16px;box-shadow:0 2px 8px rgba(20,40,55,.035)}.sfb-panel h2{margin-top:0;padding-bottom:12px;border-bottom:1px solid #edf0f2}.sfb-panel .form-table th{width:240px}.sfb-panel .form-table td{padding:14px 10px}.sfb-panel input[type=number],.sfb-panel select{min-width:120px}.sfb-toggle{display:inline-flex;gap:8px;align-items:center}.sfb-help{color:#5d6b75}.sfb-shortcodes code{display:inline-block;background:#f1f5f7;padding:7px 10px;border-radius:5px;margin:3px 4px 3px 0}';
		wp_add_inline_style('wp-color-picker',$css);
	}
	public function render_page() {
		if ( ! current_user_can('manage_options') ) return;
		$sections = array('content'=>'Breadcrumb content','display'=>'Display behaviour','appearance'=>'Appearance and layout','spacing'=>'Spacing and dimensions','advanced'=>'Advanced');
		?>
		<div class="wrap sfb-dashboard">
			<div class="sfb-hero"><h1>Starfix Breadcrumbs</h1><p>Control breadcrumb structure, visual style, spacing and responsive behaviour. Safe by default: breadcrumbs remain in normal document flow and never cover your main navigation.</p></div>
			<form method="post" action="options.php">
				<?php settings_fields('sfb_settings_group'); foreach($sections as $id=>$title): ?>
					<section class="sfb-panel"><h2><?php echo esc_html($title); ?></h2><table class="form-table" role="presentation"><tbody><?php do_settings_fields('sfb-settings','sfb_'.$id); ?></tbody></table></section>
				<?php endforeach; submit_button('Save Breadcrumb Settings','primary','submit',true); ?>
			</form>
			<section class="sfb-panel sfb-shortcodes"><h2>Adding breadcrumbs to your website</h2><p>Place this shortcode where the breadcrumb should appear. Your Starfix FASADA template already has a breadcrumb container directly below the header.</p><code>[starfix_breadcrumbs]</code><code>[sfb]</code><code>[supernova_breadcrumbs]</code><p class="sfb-help">PHP template call: <code>echo do_shortcode('[starfix_breadcrumbs]');</code></p><p class="sfb-help">The plugin does not inject a second breadcrumb automatically, preventing duplicates.</p></section>
		</div>
		<?php
	}
}
new SFB_Admin();
