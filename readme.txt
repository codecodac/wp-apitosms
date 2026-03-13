=== SelfHosted SMS for WooCommerce ===
Contributors: codecodac, dan
Tags: sms, woocommerce, notifications, order notifications, text messages
Requires at least: 5.8
Tested up to: 6.4
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Send SMS notifications to WooCommerce customers using your own SelfHosted SMS server.

== Description ==

SelfHosted SMS for WooCommerce enables you to send SMS notifications to your customers when their order status changes. Unlike other SMS plugins that rely on expensive third-party services, this plugin connects to your own SelfHosted SMS server, giving you complete control over your messaging infrastructure.

= Features =

* **Order Notifications** - Automatically send SMS when order status changes (processing, completed, shipped, etc.)
* **Customizable Templates** - Use placeholders like {customer_name} and {order_id} to personalize messages
* **Admin Notifications** - Get SMS alerts when new orders are placed
* **SMS Log** - Track all sent messages with delivery status
* **Developer Friendly** - Comprehensive hooks and functions for custom implementations
* **Opt-out Support** - Allow customers to opt out of SMS notifications at checkout
* **Custom Order Status** - Includes a "Shipped" status for tracking deliveries

= Requirements =

* WordPress 5.8 or higher
* PHP 7.4 or higher
* WooCommerce 5.0 or higher
* A running SelfHosted SMS server instance

= Developer Features =

Send SMS from your own code with simple functions:

`
// Send a single SMS
shsms_send_sms( '+1234567890', 'Hello!' );

// Send SMS to order customer with placeholders
shsms_send_order_sms( $order_id, 'Hi {customer_name}, your order #{order_id} is ready!' );

// Send SMS to WordPress user
shsms_send_user_sms( $user_id, 'Welcome {first_name}!' );
`

== Installation ==

1. Upload the plugin files to `/wp-content/plugins/api-to-sms/`
2. Activate the plugin through the 'Plugins' screen in WordPress
3. Go to SelfHosted SMS > Settings to configure your API connection
4. Enter your SelfHosted SMS server URL and API token
5. Test the connection and configure your notification preferences

== Frequently Asked Questions ==

= What is SelfHosted SMS? =

SelfHosted SMS is a self-hosted SMS gateway solution that allows you to send text messages using your own Android device as the SMS modem. This plugin connects your WooCommerce store to your SelfHosted SMS server.

= Do I need a SelfHosted SMS server? =

Yes, this plugin requires a running SelfHosted SMS server instance. Visit apitosms.com for more information on setting up your own SMS server.

= What phone number format should I use? =

Phone numbers should be 6-20 digits and can optionally start with a + sign. Example: +1234567890 or 1234567890.

= Can I customize the SMS messages? =

Yes! You can customize the message template for each order status using placeholders like {customer_name}, {order_id}, {order_total}, and many more.

= Can customers opt out of SMS? =

Yes, you can enable an opt-out checkbox at checkout that allows customers to decline SMS notifications.

== Screenshots ==

1. Settings page - Configure your API connection
2. Message templates - Customize notifications for each order status
3. SMS Log - View all sent messages and their status
4. Order page - Send custom SMS directly from order view

== Changelog ==

= 1.0.0 =
* Initial release
* WooCommerce order notifications
* Message templates with placeholders
* Admin notifications for new orders
* SMS log and tracking
* Developer hooks and functions
* Custom "Shipped" order status

== Upgrade Notice ==

= 1.0.0 =
Initial release of SelfHosted SMS for WooCommerce.

== Developer Documentation ==

For complete developer documentation including all available hooks, filters, and functions, please see the README.md file included with the plugin or visit the Documentation page in the plugin admin area.
