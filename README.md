# Echo UI Toasts for WordPress

WordPress wrapper for [Echo UI](https://github.com/deEbenkeyz/echo-ui), a framework-agnostic browser library for toast notifications and confirmation dialogs.

## Install

Copy this folder into `wp-content/plugins/echo-ui-wordpress-toastr-plugin`, then activate **Echo UI Toasts** in WordPress.

## Updates

New versions appear on the WordPress **Plugins** screen like any other plugin, including **Enable auto-updates**. Versions up to 0.4.0 have no update check, so the first version with it has to be installed by hand.

WordPress decides when to check. The plugin then reads `update.json` from the latest GitHub release. The check does not include your site's address. WordPress does send it when it downloads an update, as it does for every plugin.

## PHP usage

```php
echo_ui_toast( 'success', 'Profile saved', array(
	'description' => 'Your changes are live.',
	'duration'    => 4000,
	'context'     => 'frontend',
) );
```

A toast queued just before a redirect is carried over to the next page for logged-in users. To save one on purpose, for example from an `admin-post.php` handler:

```php
echo_ui_flash_toast( 'success', 'Import started' );
wp_safe_redirect( $url );
exit;
```

`echo_ui_flash_toast()` returns an empty string for logged-out visitors, because there is nowhere private to keep the message. Without a `context`, it shows on whichever side of the site loads next.

Supported types are `success`, `error`, `warning`, `info`, and `loading`.
Supported contexts are `admin`, `frontend`, and `auto`.

## Shortcode usage

Show a toast when the page loads:

```text
[echo_ui_toast type="success" title="Saved" description="Profile updated"]
```

Render a button that shows a toast when clicked:

```text
[echo_ui_toast label="Show toast" type="info" title="Heads up"]
```

Show a link that asks before it is followed:

```text
[echo_ui_confirm url="/leave" label="Leave group" title="Leave this group?" body="You can rejoin later." action="Leave" tone="danger"]
```

## Confirmation dialogs

Add `data-echo-confirm` to any link, button, or form. Once the person accepts, it does exactly what it would have done:

```html
<form method="post" data-echo-confirm="This cannot be undone.">
```

From PHP, `echo_ui_confirm_attribute()` returns the attribute already escaped:

```php
printf(
	'<a href="%s" %s>Delete</a>',
	esc_url( $url ),
	echo_ui_confirm_attribute( array( 'title' => 'Delete this file?', 'action' => 'Delete', 'tone' => 'danger' ) )
);
```

Tones are `default`, `warn`, and `danger`. In a danger dialog the Cancel button is focused first. A dialog is a prompt, not a permission check: keep your nonce and capability checks.

From JavaScript, `echoUiConfirm()` resolves to `false` when cancelled. Give it `onAccept` to show working, done, and retry stages:

```js
await window.echoUiConfirm({
	title: 'Delete event',
	tone: 'danger',
	onAccept: () => deleteEvent()
});
```

Echo UI's own `Echo.confirm` and `Echo.bindForms` also work.

### Site dialog

**Echo UI > Site dialog** opens a message by itself and asks visitors to accept it. You choose the text, buttons, link, audience, pages, delay, and how often it returns. It never covers the page it links to. The answer is remembered in the visitor's browser and announced on the page:

```js
document.addEventListener('echo-ui-site-dialog', (event) => {
	console.log(event.detail.accepted);
});
```

It is not a cookie-consent tool: it does not block scripts or keep a record of who agreed.

## Rules

**Echo UI → Rules** shows a toast or a dialog when something happens, with no code. Each rule has three parts:

- **When:** a page is opened, someone scrolls, is about to leave, goes idle, clicks something, sends a form, or logs in. With WooCommerce: a product is added to the cart without a reload, an order is placed, or a product is low in stock. Developers can also name their own JavaScript event.
- **For:** everyone, guests or members; every page, the front page or chosen pages; and how often each person sees it.
- **Show:** a toast or a dialog, with an optional button that opens a link.

Titles and messages can use `{name}`, `{site}`, and on low-stock rules `{product}` and `{stock}`.

"A form is sent" listens for the success events of Contact Form 7, WPForms, Gravity Forms, Fluent Forms and Elementor forms, so the form has to send without reloading the page. How often a rule was seen is kept in the visitor's browser, not on your server.

Fire a rule from your own code with its event name:

```js
document.dispatchEvent(new Event('my-event'));
```

Decide in PHP whether a rule applies to the page:

```php
add_filter( 'echo_ui_toasts_rule_applies', function ( $applies, $rule ) {
	return $applies && ! is_page( 'checkout' );
}, 10, 2 );
```

## JavaScript usage

The plugin loads Echo UI as `window.Echo` and also exposes a small helper:

```js
window.echoUiToast('success', 'Saved', {
	description: 'Your changes are live.',
	context: 'frontend'
});
```

AJAX and REST JSON responses may include a toast payload. Frontend responses must use `context: 'frontend'` or `context: 'public'`.

```json
{
	"success": true,
	"data": {
		"toast": {
			"type": "success",
			"title": "Import completed",
			"context": "admin"
		}
	}
}
```

Only responses from the site's own origin are read. Allow another one with a filter:

```php
add_filter( 'echo_ui_toasts_trusted_origins', function ( $origins ) {
	$origins[] = 'https://api.example.com';

	return $origins;
} );
```

In toasts from responses, PHP, or markup, every field is treated as text and `icon` can only be a character or emoji. To use an SVG icon, pass it to `window.echoUiToast()` from your own script, and never build it from user input.

## Configuration

Go to **Echo UI** in the WP Admin menu (or click **Settings** under the plugin on the Plugins screen) to open the Notification Center. Changes are previewed live in the page before you save.

The settings page controls:

- WP Admin Dashboard notifications
- Public Frontend notifications
- toast position, with a separate one for phones
- color theme (match the site, light, dark, or the visitor's device), toast style, width, corner radius, gaps, and accent colors
- default dialog wording and the site dialog
- whether assets load on every public page or only where needed, and whether AJAX/REST responses are read
- maximum visible toasts
- enter and exit animations
- per-type durations for success, info, warning, error, and loading
- sound and volume
- history, history limit, and which toast types appear in history
- settings page theme: dark (default), light, or auto (follows the OS)

Frontend notifications are enabled by default.

Filter the default Echo UI config:

```php
add_filter( 'echo_ui_toastr_config', function ( $config ) {
	$config['position'] = 'bottom-right';
	$config['sound']['enabled'] = false;

	return $config;
} );
```

Other filters: `echo_ui_toasts_load_frontend`, `echo_ui_toasts_show_site_dialog`, `echo_ui_toasts_rule_applies`, `echo_ui_toasts_admin_notices`, and `echo_ui_toasts_capture_admin_notice`.

## WooCommerce

When WooCommerce is active, cart, checkout, and account notices are shown as toasts instead of inline banners. This covers both the classic shortcode pages and the Cart and Checkout blocks. The first link in a notice (for example **View cart**) becomes a button on the toast. Turn this off under **Where toasts show**, or per request:

```php
add_filter( 'echo_ui_toasts_woocommerce_notices', '__return_false' );
```

Toasts queued from PHP can carry the same kind of link:

```php
echo_ui_toast( 'success', 'Order placed', array(
	'action'  => array( 'label' => 'View order', 'url' => $order_url ),
	'context' => 'frontend',
) );
```

## Bundled library

This plugin vendors Echo UI `0.2.0` browser assets:

- `assets/vendor/echo-ui/echo.umd.js`
- `assets/vendor/echo-ui/style.css`

The settings page font, Figtree (SIL Open Font License 1.1), is bundled in `assets/vendor/figtree/`.

## Development

Requires PHP 7.4+ and Composer.

```bash
composer install       # dev tools: PHPUnit, Brain Monkey, WPCS, wp-cli i18n
composer test          # unit tests (no WordPress or database needed)
composer lint          # WordPress Coding Standards (composer lint:fix to auto-fix)
composer make-pot      # regenerate languages/echo-ui-toasts.pot
bin/build-zip.sh       # installable zip in dist/, dev files excluded
```

GitHub Actions runs the tests on PHP 7.4–8.4, PHPCS, a JavaScript syntax check, and a POT freshness check on every push. Pushing a tag such as `v0.2.1` (matching the plugin version) publishes a GitHub release with the zip attached.
