=== Starfix Breadcrumbs ===
Contributors: starfix
Tags: breadcrumbs, navigation, seo, schema
Requires at least: 5.8
Requires PHP: 7.4
Stable tag: 3.0.0
License: GPLv2 or later

Responsive WordPress breadcrumbs with hierarchy support, Schema.org markup, shortcodes and a visual settings dashboard.

== Description ==

Starfix Breadcrumbs generates accessible breadcrumb navigation for pages, posts, taxonomies, archives and custom post types. Version 3.0 includes a redesigned dashboard with layout, colour, typography, spacing and responsive settings.

Breadcrumbs remain in normal document flow. The old sticky positioning that could overlap the Starfix main navigation has been removed and disabled during upgrade.

== Installation ==

1. Upload the plugin folder to /wp-content/plugins/.
2. Activate Starfix Breadcrumbs.
3. Open Dashboard > Breadcrumbs and configure the appearance.
4. Add [starfix_breadcrumbs] where the breadcrumb should display.

== Shortcodes ==

[starfix_breadcrumbs]
[sfb]
[supernova_breadcrumbs]

Supported attributes include separator, home_text, show_home, show_current, show_on_front, link_current, schema, max_length, class and id.

== Developer usage ==

Use do_shortcode( '[starfix_breadcrumbs]' ) in a theme template. Existing sfb_crumbs, sfb_output and sfb_settings filters are retained.
