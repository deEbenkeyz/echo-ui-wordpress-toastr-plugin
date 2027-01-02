=== Echo UI Toasts ===
Contributors: onkyer-studio-labs
Tags: toast, notifications, dialog, popup, woocommerce
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.5.1
License: MIT
License URI: https://opensource.org/licenses/MIT

Toast notifications and confirmation dialogs for WP Admin, WooCommerce, and the public site.

== Description ==

Echo UI Toasts bundles Echo UI and exposes it to WordPress through frontend assets, a PHP helper, and a shortcode.

It can run in WP Admin and on the public frontend. Public frontend notifications are enabled by default and can be disabled in the Echo UI admin menu.

== Usage ==

Queue a toast from PHP:

`echo_ui_toast( 'success', 'Profile saved', array( 'description' => 'Your changes are live.', 'context' => 'frontend' ) );`

Show a toast with a shortcode:

`[echo_ui_toast type="success" title="Saved" description="Profile updated"]`

Render a trigger button:

`[echo_ui_toast label="Show toast" type="info" title="Heads up"]`

Ask before a link is followed:

`[echo_ui_confirm url="/leave" label="Leave group" title="Leave this group?" action="Leave" tone="danger"]`

Save a toast for the next page, before a redirect:

`echo_ui_flash_toast( 'success', 'Import started' );`

AJAX and REST JSON responses can include `toast` or `toasts` payloads. Public frontend payloads should use `context: "frontend"` or `context: "public"`.

== Settings ==

The Echo UI settings page lets administrators customize admin/frontend visibility, toast position, maximum visible toasts, animations, appearance, per-type durations, sounds, toast history, confirmation dialogs, a site dialog visitors are asked to accept, and where assets load.

== Updates ==

The plugin checks its GitHub releases (github.com) for new versions when WordPress looks for plugin updates, and WordPress downloads updates from there. The check does not include your site's address; WordPress does send it when downloading an update, as it does for every plugin.

== Rules ==

Under Echo UI > Rules you can show a toast or a dialog when something happens, without code: a page is opened, someone scrolls, is about to leave, goes idle, clicks something, sends a form, or logs in. With WooCommerce there are also rules for adding to the cart, placing an order, and low stock. Choose who sees each rule, on which pages, and how often.

== Changelog ==

= 0.1.0 =
Initial WordPress wrapper for Echo UI 0.1.0.

= 0.1.1 =
Improved admin settings UI, Select2 dropdowns, dual-surface controls, and cache-busted admin assets.

= 0.1.2 =
Refined the admin dashboard layout, tightened spacing, and improved desktop panel rhythm.

= 0.1.3 =
Added a dark, light, and auto theme switcher for the settings page. Dark is the default.

= 0.1.4 =
Redesigned the settings page as the Notification Center: live toast preview, position picker, per-type durations with readable hints, sound test, history type chips, copyable developer snippet, and a save bar that tracks unsaved changes. Select2 is no longer loaded.

= 0.1.5 =
WooCommerce notices now reliably become toasts (collected before WooCommerce prints them), with links such as "View cart" kept as a toast button. Toggle it under Where toasts show. The settings page font is now bundled instead of loaded from Google Fonts.

= 0.1.6 =
Admin notices are parsed reliably: only real WordPress status notices become toasts, promotional banners and hidden notices are left alone, and notice links become toast buttons. New "Admin notices as toasts" switch. Shortcode toast buttons now work when added to the page later (popups, AJAX content). Settings are removed when the plugin is deleted. Tested with WordPress 7.1.

= 0.2.0 =
WooCommerce Cart and Checkout block notices now show as toasts. New Animation speed and "Types that play a sound" settings. One Echo UI menu entry (the old Settings page redirects), a Settings link on the Plugins screen, and a warning before leaving the settings page with unsaved changes. Translation-ready with a bundled POT file. Notices with several paragraphs keep their spacing.

= 0.2.1 =
Long toast descriptions are clamped by default and reveal on hover, focus, or click. Settings dropdowns now progressively enhance with Select2/SelectWoo when that library is present.

= 0.3.0 =
Security: fixed a cross-site scripting hole where a post by a Contributor, or a JSON response from any domain, could run a script through a toast icon. WooCommerce block notices are now parsed safely too. Only responses from your own site can show toasts. Please update.

New: confirmation dialogs (shortcode, data-echo-confirm attribute, PHP and JavaScript), a site dialog that asks visitors to accept a message, toasts that survive a redirect, appearance settings (theme, style, size, gaps, colors), a separate position for phones, and an option to load assets only where needed. Updated to Echo UI 0.2.0.

Fixed: links such as "View cart" were missing from toasts shown on page load, a second success or error message was dropped, toasts could get stuck after a touch scroll, one toast with its own position moved all later ones, and admin alerts could appear in the public site's history. Timers now pause on keyboard focus, text contrast is better, and messages still show when JavaScript is off. The settings page no longer overflows on medium and small screens.

= 0.4.0 =
New: Rules. Show a toast or a dialog when something happens on your site, with ready-made examples to start from and no code.

= 0.5.0 =
New: updates. New versions now appear on the Plugins screen, and you can turn on auto-updates. Install this version by hand one last time.

= 0.5.1 =
Fixed: dark mode on the Echo UI screens. Menu text stays readable when you point at it, field borders are easier to see, and browser controls, notices, toasts and the "Delete this rule?" question now match the dark screen. Switched-off rules are easier to read in every theme.
