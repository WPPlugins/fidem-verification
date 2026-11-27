=== Fidem: AI Agent Check for WooCommerce ===
Contributors: fidemcheck
Tags: ai agents, chatgpt, agentic commerce, woocommerce, verification
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.4.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Free report: can an AI agent like ChatGPT buy in your shop? Then prove who runs it with a signed file that agents can check.

== Description ==

**Can an AI agent buy in your shop?** Press one button in the plugin settings and Fidem answers five questions for free: whether agents such as ChatGPT, Claude or Perplexity can get in, read your products and prices, know which company runs the shop, find your return terms and pay. You get the result in your dashboard and a full report with what to fix, in steps you can forward to whoever runs your site.

AI agents are starting to buy for people. Before paying, an agent needs to know which company is behind a shop, and a copied legal notice proves nothing. Fidem verifies the company behind a domain and signs a Merchant Verification File (MVF), an open standard that any agent can check without calling Fidem.

This plugin connects your WordPress or WooCommerce site to Fidem:

* **Domain proof without DNS.** It serves `/.well-known/fidem-verification.txt` with your sign-up code, so Fidem can check that the domain is yours.
* **Your signed file on your own domain.** It redirects `/.well-known/merchant-verification.json` to your signed file at fidemcheck.com, so agents find it where they look, and Fidem renews it every week without touching your site.
* **The seal, only when it is true.** It shows the Fidem seal in the footer, or wherever you put the `[fidem_sello]` shortcode, only while Fidem says your shop is verified. If the verification lapses, the seal disappears on its own.

It works with WooCommerce and with any WordPress site. It adds no tracking, no cookies and nothing to your checkout, and it sends nothing about your customers or orders.

Fidem has a Free plan (domain proven, company checked against the official register) and a paid Verified plan with the signed file and the seal. The plugin is the same for both.

== Installation ==

1. Sign up your shop at https://fidemcheck.com/for-shops.html. You get a sign-up code by email.
2. Install and activate the plugin.
3. Go to WooCommerce, Fidem (or Settings, Fidem if you do not use WooCommerce), paste the code and save.
4. In your Fidem account page, press «Check».

== Frequently Asked Questions ==

= Do I need to change my DNS? =

No. The plugin serves the proof file. If your server does not pass `/.well-known/` to WordPress, Fidem also accepts a DNS record, as explained in your account page.

= What does an AI agent see? =

The agent looks up your domain at Fidem (by API or MCP) or reads your signed file. It sees which company runs the shop, the official register it was checked against and until when the verification is valid. Fidem gives no score and no buying advice.

= Is my data sent anywhere? =

Only your own domain name, to check your status at Fidem and, when you press «Look at my shop», to make your free report. See External services below.

== External services ==

This plugin connects to Fidem (fidemcheck.com), the verifier that issues the signed file.

* **What is sent:** the domain name of your site, and nothing else. No personal data, customer data or order data.
* **When:** in the background through WP-Cron, about once an hour while the seal is shown, when an admin opens the dashboard and the saved status is more than an hour old, and when you open the plugin settings page or press «Check status now». Your visitors' pages never wait for this request: they only read the status saved in your database.
* **Why:** to know whether your shop is verified, so the seal is only shown while it is.
* **Endpoint:** `https://fidemcheck.com/v/your-domain` (JSON)
* The seal image is loaded from `https://fidemcheck.com/v/your-domain/sello.svg` by your visitors' browsers when the seal is shown.
* When an agent requests `/.well-known/merchant-verification.json` on your site, it is redirected to `https://fidemcheck.com/v/your-domain/merchant-verification.json`.
* To keep the copy of your signed identity (IETF format) that your site serves at `/.well-known/merchant-identity.json`, the plugin downloads it from `https://fidemcheck.com/v/your-domain/merchant-identity.json` in the same background check. Only your domain name is sent.

* **Free report:** only when an admin presses «Look at my shop» or «Look again» on the plugin settings page, the plugin sends your domain name to `https://fidemcheck.com/api/v1/informe/plugin` (JSON). Fidem reads your public pages as any visitor would and returns five results and a private link to the full report. Nothing else is sent.

Fidem terms of service: https://fidemcheck.com/legal-notice.html
Fidem privacy policy: https://fidemcheck.com/privacy.html

== Changelog ==

= 0.4.2 =
* The full report opens in English when your dashboard is not in Spanish.

= 0.4.1 =
* New name, description and icons. No change in what the plugin does.

= 0.4.0 =
* New on the settings page: a free report on whether an AI agent can buy in your shop, with five questions and a link to the full report. It only runs when you press the button.

= 0.3.2 =
* The seal is drawn inside your page instead of loading an image from fidemcheck.com: your visitors' browsers never contact Fidem, and the seal never shows as a broken image.

= 0.3.1 =
* If an agent asks for /.well-known/merchant-identity.json before the first copy arrives, or after it expires, the plugin asks for a fresh one at once instead of waiting for the next hourly run.

= 0.3.0 =
* Serves /.well-known/merchant-identity.json from your own site (IETF draft-anders-merchant-identity-assertions), from a copy kept in your database and refreshed in the background. No redirect, as the draft requires.
* Authorizes Fidem as the issuer with a delegation document (/.well-known/mia-delegation.json) signed by a key only your site holds (/.well-known/mia-keys.json), so no extra DNS record is needed.

= 0.2.0 =
* The status check never runs while a visitor's page is built: it runs in the background (WP-Cron) or from the dashboard.
* Uses the lighter public endpoint /v/your-domain. A saved status older than three days hides the seal.

= 0.1.0 =
* First version: domain proof by file, delegated signed file and seal shown only while the shop is verified.
