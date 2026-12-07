=== Dealroot – Lead Tracking & UTM Attribution for Contact Forms ===
Contributors: leadwon
Tags: utm, lead tracking, attribution, gclid, google ads
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.3.6
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Track where every lead comes from: UTM, gclid, ads and searches for Contact Form 7, WPForms, Elementor and 20+ form plugins. Follow leads to sales.

== Description ==

Dealroot is a lead tracking and UTM attribution plugin for WordPress. It saves every enquiry from Contact Form 7, WPForms, Gravity Forms, Elementor forms and 20 more form plugins with its source: UTM parameters, gclid and the other click IDs, the referrer and the landing page.

Most small businesses know how many visitors they get, but not which of them became customers. Dealroot closes that gap without a CRM.

https://www.youtube.com/watch?v=WUpZVI_ou2I

When someone sends one of your forms, Dealroot stores the enquiry with how that person found you: the ad, the search engine, the social post or the website that linked to you. Mark the lead as contacted, won or lost with its value, and see which channels earn you money. You do not need to run ads: organic search, social media, AI assistants, newsletters and referrals are tracked from the first visit.

= What you get =

* **Leads to follow up** – an overview of what waits for an answer, every lead in a list or on a board, and a timeline from the first visit to the sale.
* **25 form plugins and page builders** – see the list below. A form scan finds every form on your site, also those built without a form plugin.
* **The source of every enquiry** – UTM parameters and click IDs of Google, Microsoft, Meta, TikTok, LinkedIn and more, the referrer and the landing page, for the first and the latest visit, sorted into channels that make sense worldwide.
* **Reports with charts** – revenue next to ad costs, enquiries and customers by channel, campaign, page, form, device and city, when enquiries arrive and how fast you answer, for any period and as a PDF.
* **Phone, WhatsApp and email clicks** – counted per channel, so a call can still be credited to its ad.
* **Form analytics** – how many visitors start and send each form, and at which field the others give up. Only anonymous daily totals are stored.
* **Live view and map** – who is on your site right now, and where your visitors and leads come from.
* **AI assistant, one switch** – every enquiry summed up, sorted and checked for spam, drafts of your answers, a confirmation within a minute, and questions about your leads in plain words. Optional, see External services.
* **The source in your own forms** – hidden fields such as utm_source, gclid or dealroot_channel are filled when a form is sent, so the source reaches any CRM your form plugin is connected to, and it can be added below the notification emails of every form.
* **Telegram, Google Sheets and webhooks** – every new lead on your phone, as a row in your own Google Sheet, or in Make, Zapier, n8n or your own system.
* **WooCommerce and other shops** – paid orders become won deals with their source.
* **Offline conversions** – won deals go to Google Ads by themselves: Google Ads fetches them from your site once a day (scheduled upload). Files for Microsoft Advertising and Meta to import.
* **Google Tag Manager** – optionally a generate_lead event in the dataLayer for every sent form, with source, campaign and keyword, so your own tags can use it. Works alongside GTM4WP.
* **Ask your AI assistant** – Claude, ChatGPT and other assistants connect over MCP and answer questions such as "Which campaign brought the most customers last month?". In claude.ai or ChatGPT you add your site as a connector, sign in and allow it.
* **Privacy** – first-party cookie only, or no cookie at all, optional wait for cookie consent (Google Consent Mode v2, Cookiebot, CookieYes, Complianz, the WP Consent API or your own banner), data retention and the WordPress personal data tools.

= Dealroot Pro =

Everything above is free and stays free. [Dealroot Pro](https://dealroot.net/pricing/) is an add-on for businesses that advertise and work with a CRM:

* **Conversions to Google Ads, Microsoft Advertising, Meta, TikTok and LinkedIn** – leads you mark as qualified or won are reported with the deal value to the platform that brought the visitor, so the ads learn which clicks become customers.
* **Recordings and a click map** – watch a visit as the visitor saw it, with rage clicks, errors and forms left unsent marked, and see where visitors click and how far they scroll. What is typed into fields is never recorded.
* **Phone calls** – calls from CallRail, WhatConverts or any other call tracker become leads with the ad that brought them.
* **Ad spend and return on ad spend** – costs are imported from Google Ads, Microsoft Advertising and Meta every hour, for the cost per lead, the cost per customer and the return on ad spend of each channel, source and campaign.
* **Profit, not only revenue** – margins per product category or the cost of goods in WooCommerce, for the profit on ad spend.
* **CRM and email marketing** – HubSpot, Pipedrive, HighLevel, monday.com, ActiveCampaign, Zendesk Sell, Insightly, Nutshell, Bitrix24, Brevo and Mailchimp, connected with one click or one key, in both directions. Any other CRM by webhook.
* **Spam filter** – sales pitches and bot submissions are put aside automatically.
* **Team and reminders** – owners, follow-up dates, reminders, and new leads in Slack or Microsoft Teams.
* **For agencies** – all client sites on one screen, white label and a monthly report for each client.

[Compare the plans](https://dealroot.net/pricing/)

= Supported form plugins =

* Contact Form 7, WPForms, Gravity Forms, Fluent Forms, Ninja Forms, Formidable Forms, Forminator, JetFormBuilder, Everest Forms, WS Form, SureForms, MetForm, HappyForms and Jetpack Forms
* Elementor Pro, Divi, Bricks, Beaver Builder, Thrive, Kadence Blocks, Spectra and Otter Blocks
* Mailchimp for WordPress, MailPoet, Ultimate Member and the WooCommerce checkout
* Embedded HubSpot and Tally forms with the answers; Typeform and Calendly with their source
* Any other HTML form: tick it after the form scan, or add `data-dealroot` to the form tag
* Custom code via `do_action( 'dealroot_capture', $form_id, $form_name, $fields )`

= Video tutorials =

Short how-to videos on the [Dealroot YouTube channel](https://www.youtube.com/@dealroot):

* [Track UTM parameters and gclid in Contact Form 7](https://www.youtube.com/watch?v=DToD4FHOcpE)
* [Track UTM parameters and gclid in WPForms](https://www.youtube.com/watch?v=CQN2hfYBO_o)
* [Track UTM parameters and gclid in Gravity Forms](https://www.youtube.com/watch?v=Ui5DY_5ofd8)
* [Track UTM parameters and gclid in Elementor Pro forms](https://www.youtube.com/watch?v=t2ep9aILDz8)
* [Track UTM parameters and gclid in Fluent Forms](https://www.youtube.com/watch?v=aHRs97LCZH0)
* [Track UTM parameters and gclid in Ninja Forms](https://www.youtube.com/watch?v=snMXcDCWsrk)
* [Track UTM parameters and gclid in Forminator](https://www.youtube.com/watch?v=wTGSL3jPsKE)
* [See the Google Ads keyword of every lead](https://www.youtube.com/watch?v=nL99fhhObZo)
* [Send won leads to Google Ads as offline conversions](https://www.youtube.com/watch?v=I7x5GIK5Fak)
* [Track phone and WhatsApp clicks by ad and campaign](https://www.youtube.com/watch?v=ow8mXiRjW94)
* [See who is on your site right now](https://www.youtube.com/watch?v=RFkQCjnTcWU)
* [Which ad brought this WooCommerce order?](https://www.youtube.com/watch?v=0e2iS8lGR_s)

= Translations =

English, German, French, Spanish, Italian, Dutch, Polish, Ukrainian and Russian are included.

= Credits =

The Dealroot screens use the Geologica typeface by the Geologica Project Authors, licensed under the SIL Open Font License 1.1, included in the plugin. The outlines of countries and towns on the maps come from [Natural Earth](https://www.naturalearthdata.com/), in the public domain, and ship with the plugin; the maps load nothing from other servers.

== Installation ==

1. Install and activate the plugin.
2. Open **Leads → Forms** and click **Scan site**. Untick forms that are not enquiries and save.
3. Go to **Leads → Settings** and choose how to handle cookie consent.
4. Optional: connect a Telegram bot to get notified about new leads.
5. Submit one of your forms through a link such as `https://example.com/?utm_source=test&utm_medium=cpc` and open **Leads → All leads**.

== Frequently Asked Questions ==

= Does Dealroot slow down my site? =

No. The tracker is a small script that loads after the page. The requests it sends while a page is open load only Dealroot, through a small must-use plugin it puts in wp-content/mu-plugins/dealroot-light.php, so they do not wait for the shop, the theme or other plugins. Should another plugin need to see these requests, add `define( 'DEALROOT_FULL_REQUESTS', true );` to wp-config.php, or return false from the filter `dealroot_light_requests`.

= Do I need to change my forms? =

No. Dealroot reads the tracking cookie when a supported form plugin processes a submission. No hidden fields are needed.

= Do I need Google Ads or another ad account? =

No. The reports show which search engines, social networks, AI assistants, newsletters and websites bring you enquiries and customers, with or without ads. Ad accounts only matter if you want to send won deals back to them.

= Which forms are saved as leads? =

Every form of a supported form plugin, unless you untick it under Leads → Forms. Other forms are saved once you tick them there after a scan. Forms embedded from other services, such as Calendly or Typeform, run on their servers and are listed for your information only.

= Does it work with caching plugins and CDNs? =

Yes. The tracking script runs in the visitor's browser, so cached pages are tracked correctly.

= Is it GDPR compliant? =

Dealroot stores data only in your own WordPress database and sends nothing to third parties. Campaign tracking cookies usually require consent in the EU, so enable one of the consent options under Leads → Settings. Dealroot reads the marketing consent of Cookiebot, CookieYes, Complianz, every banner with the WP Consent API, and Google Consent Mode v2 set by any other banner. It also suggests text for your privacy policy under Settings → Privacy.

= Do I need Google Tag Manager? =

No. Dealroot works without it. If you use Google Tag Manager, e.g. with GTM4WP, turn on Leads → Settings → Tracking → Tag managers: every sent form then adds a generate_lead event to the dataLayer, with lead_source and a dealroot object holding the form, source, medium, campaign, keyword, click ID and landing page. Dealroot also reads the purchase events of your shop from the dataLayer, so orders become won deals with their source.

= How do I add the lead source to my notification email? =

Turn on Leads → Settings → Forms → Source in your forms: the channel, source, campaign and landing page are then added below the notification emails of all your forms, without changing them; emails to the visitor stay as they are. Or put `{dealroot_attribution}` where you want it in the email of any form plugin. `{dealroot_channel}`, `{dealroot_source}`, `{dealroot_campaign}`, `{dealroot_keyword}`, `{dealroot_click_id}` and `{dealroot_landing_page}` insert single values.

= How do I pass the source to my CRM through my form plugin? =

Add hidden fields named `utm_source`, `utm_medium`, `utm_campaign`, `utm_term`, `gclid` or after any of the tags, e.g. `dealroot_channel`. Dealroot fills them when the form is sent, on the server, so cached pages and blocked scripts do not matter. The values are then stored in the form plugin's own entries and go wherever it sends them: its CRM add-ons, Zapier or Make. In Gravity Forms the parameter name or the label counts, in WPForms the label, in Formidable Forms the field key or the label.

= Does it count calls and WhatsApp messages? =

Dealroot counts clicks on phone, WhatsApp, email, Telegram, Viber and map links and attributes them to the channel the visitor came from. It cannot know whether the call was answered, so clicks are reported separately from leads.

= How do I send won deals to Google Ads? =

Your existing conversions, for example form submissions counted by the Google tag, cannot receive uploaded sales, so you create one more conversion of the type "Import → Track conversions from clicks". Leads → Settings → Sales shows each step and the name to paste, for Google Ads and for Microsoft Advertising. Then copy the file address shown there and add it in Google Ads under Goals → Conversions → Uploads → Schedules, with HTTPS as the source: Google Ads fetches your won deals every day by itself. You can also download the file under **Export conversions** on the Leads screen and upload it by hand. Dealroot Pro reports qualified leads and won deals right away through the Google Ads API, with keywords and ad spend.

= The deal closes by phone weeks later. Who tells Dealroot? =

You do, with one click: open the lead and mark it as won with the amount. Dealroot reminds you of enquiries you have not followed up. With Dealroot Pro it can happen by itself: when the deal is won in your CRM (HubSpot, Pipedrive and others), or when the customer from the enquiry gets an invoice in Stripe, Lexware Office or sevDesk, the lead is marked as won with the amount and the sale is reported to your ads.

= Can I capture a form from my theme or page builder? =

Yes. Scan your site under Leads → Forms and tick the form, or add `data-dealroot="Quote request"` to the `<form>` tag. Dealroot then saves the submission in the background without changing how the form works.

= Can I get leads on WhatsApp? =

Connect a webhook to Make, Zapier or n8n and add a WhatsApp step there. Each lead also has a WhatsApp button that opens a chat with the person.

= How do I watch the Clarity recording of a lead? =

Add Microsoft Clarity to your site, with its WordPress plugin or the tracking code. Dealroot finds it on its own: open a lead and click "Watch in Microsoft Clarity". Clarity keeps recordings for 30 days unless you mark them as favourites. In Clarity, the smart events dealroot_form_sent and dealroot_contact_click show all visits that ended in an enquiry.

= Is it only for one country? =

No. Currency and phone country follow your site language (or WooCommerce), dates and amounts are shown in each user's language, the admin works in right-to-left languages, and the channel rules know the main search engines and social networks of Europe, the Americas, Asia and the CIS.

= Can I capture a form with custom code? =

Yes:

`do_action( 'dealroot_capture', 'quote-form', 'Quote request', array( array( 'label' => 'Email', 'type' => 'email', 'value' => $email ) ) );`

= How do I connect Claude or ChatGPT? =

Copy the MCP address from Dealroot → Settings → AI assistant. In claude.ai, open Customize → Connectors, click + → Add custom connector and paste it; in ChatGPT, add it as a connector in developer mode. You sign in to WordPress, allow the assistant, and it can answer questions about your leads. Your site needs https and pretty permalinks. You can disconnect an assistant on the same settings screen.

== External services ==

Dealroot stores leads, visits and contact clicks in your WordPress database. Nothing is sent anywhere unless you turn on one of the features below.

= AI assistants (MCP) =

When you connect an AI assistant such as Claude or ChatGPT, it receives the leads and reports it asks for, with the rights of the WordPress user who allowed it. Some assistants identify themselves with an address of their own (a client ID metadata document); Dealroot then loads that document from the assistant's website, e.g. claude.ai, to show its name and check where to send you back. Nothing is sent before you connect an assistant. The privacy policy and terms of the assistant you connect apply, e.g. [Anthropic privacy policy](https://www.anthropic.com/legal/privacy), [OpenAI privacy policy](https://openai.com/policies/privacy-policy/).

= Telegram =

When you connect Telegram under Leads → Settings, your site uses the Telegram Bot API (api.telegram.org) with the bot token you enter. Each new lead is sent to the chat you choose with its name, email address, phone number, form, source and message; "Send test message" sends a sample. Your site sets itself as the webhook of the bot, so Telegram passes on what you write or press in that chat: buttons, replies, forwarded chats and voice messages. Voice messages and forwarded files are downloaded from api.telegram.org to read them, see "Dealroot AI assistant". Telegram's [terms of service](https://telegram.org/tos) and [privacy policy](https://telegram.org/privacy) apply.

= Webhook =

When you enter a webhook URL under Leads → Settings, every new lead, every status change and the test lead are posted to that URL with the contact details, the fields sent and the source. You choose the service, e.g. Make, Zapier or n8n, and its own terms and privacy policy apply.

= Google Sheets =

Only when you click "Connect Google Sheets" under Leads → Settings, your site signs up at Dealroot Cloud (https://cloud.dealroot.net), see "Dealroot AI assistant", and you sign in to Google through it. The only permission asked for is drive.file: the plugin can open only the sheets it created. Your site gets a short-lived access token from Dealroot Cloud and sends the leads to the Google Sheets API (sheets.googleapis.com) itself – every lead that is not spam, again when its status or value changes, with ID, date, name, email address, phone number, form, status, value, source, landing page and the fields sent. No lead passes through Dealroot Cloud. Google's [terms](https://policies.google.com/terms) and [privacy policy](https://policies.google.com/privacy) apply, and the [Dealroot privacy policy](https://dealroot.net/privacy-policy/) to Dealroot Cloud.

= Website icons =

Only when you turn on "Website icons" under Leads → Settings → Privacy, or click "Show website icons" below the sources report, your server loads the icon of each website in that report from the website itself, e.g. https://google.com/favicon.ico, and keeps it for a month. The request contains no data about your site, its visitors or its users. The terms and privacy policy of each website apply.

= Dealroot AI assistant (optional) =

Only when you turn on the AI assistant under Leads → Settings, your site signs up once at Dealroot Cloud (https://cloud.dealroot.net), the service of the makers of this plugin in the European Union: it fetches a one-time proof from your site's address, then gives the site a key to sign its requests. Texts are then sent only for a feature you use:

* each new enquiry with the form name, your site's language and the topics used before, for its summary, topics and kind, and for the confirmation email if you turn it on;
* for "Write with AI" and "Translate", the enquiry with the person's name, your name, your site's name and your quick replies, or the text to translate;
* a question under "Ask about your leads" or in Telegram, with the questions before it, your site's name and address, the names of your channels, topics and forms, a few totals, and for orders the names of recent leads; the numbers of an answer are counted on your site;
* a chat, text file, email or voice message you forward in Telegram or record in the plugin;
* once a week, the summaries of enquiries about frequent topics and the figures of "Your week in short"; with Dealroot Pro, the texts of its own AI features.

Email addresses, phone numbers and consent fields are left out, and contact details left in a text are removed before a language model sees it. The text goes to Mistral AI (Paris, France), running in the European Union; when it is not available or the monthly allowance is used up, a model on Dealroot's own server answers. Voice messages are written down on Dealroot's own server. Dealroot Cloud does not store or log texts, audio or answers, and they are not used for training. Mistral AI processes them under its [commercial terms](https://legal.mistral.ai/terms/commercial-terms-of-service) and [privacy policy](https://legal.mistral.ai/terms/privacy-policy).

With Dealroot Pro you can enter your own API key of OpenAI, Google Gemini, Anthropic Claude or Mistral AI instead. It is checked once and kept encrypted at Dealroot Cloud, and the texts go through Dealroot Cloud to that provider under your contract with it: [OpenAI](https://openai.com/policies/) ([privacy](https://openai.com/policies/privacy-policy/)), [Google Gemini API](https://ai.google.dev/gemini-api/terms) ([privacy](https://policies.google.com/privacy)), [Anthropic](https://www.anthropic.com/legal/commercial-terms) ([privacy](https://www.anthropic.com/legal/privacy)).

Turning the assistant off removes the sign-up. Dealroot Cloud [terms](https://dealroot.net/terms/) and [privacy policy](https://dealroot.net/privacy-policy/).

= City databases (optional) =

Only when you turn on "Cities of visitors" under Leads → Settings → Tracking, your server downloads location files into wp-content/uploads/dealroot, and the city of each visitor or lead is looked up on your own server. Turning the setting off deletes them. The downloads contain no data about your site or its visitors.

* The free IP to City Lite database of [DB-IP](https://db-ip.com) (https://download.db-ip.com/free/), right away and then monthly, under [Creative Commons Attribution 4.0](https://creativecommons.org/licenses/by/4.0/); DB-IP's [privacy policy](https://db-ip.com/privacy.php) applies.
* The postcode list of your site's country from [GeoNames](https://www.geonames.org) (https://download.geonames.org/export/zip/), and of another country when a lead from there gives a postcode or town, renewed every three months, under [Creative Commons Attribution 4.0](https://creativecommons.org/licenses/by/4.0/).
* Only if you enter a MaxMind account ID and license key: GeoLite2 City from MaxMind (https://download.maxmind.com), right away and then weekly; the request carries your ID and key. Used under the [GeoLite2 EULA](https://www.maxmind.com/en/geolite2/eula); MaxMind's [privacy policy](https://www.maxmind.com/en/privacy-policy) applies. This product includes GeoLite2 data created by MaxMind, available from https://www.maxmind.com.

= Microsoft Clarity =

Dealroot does not add Clarity. If the Clarity tag is already on a page, visits in which a form was sent or a contact link was clicked are marked with the events "dealroot_form_sent" and "dealroot_contact_click" through Clarity's own script and kept, so you can open the recording from the lead. No form data is passed on. Microsoft's [Clarity terms](https://clarity.microsoft.com/terms) and [privacy statement](https://privacy.microsoft.com/privacystatement) apply.

== Screenshots ==

1. The overview: key figures of the period, what needs your attention and where your leads come from.
2. Leads on the board. Drag a lead to the next stage; marking it as won asks for the amount.
3. All leads with their channel, campaign, status and value.
4. A lead with its stage, the keyword, a quick reply and the deal value.
5. The form scan lists every form of your site, also those built without a form plugin.
6. Settings in sections, with switches.

== Changelog ==

= 1.3.6 =
* New: Google Ads fetches your won deals by itself once a day. Settings → Sales → Google Ads shows a private file address; add it in Google Ads as a scheduled upload, and every deal you mark as won with a Google click goes to Google Ads as an offline conversion, with its value. No file to download, no account to connect.

= 1.3.5 =
* New: when the time zone of the site is UTC, or a fixed offset, and you are somewhere else, the overview offers to set the site to your time zone in one click. Otherwise "today" in Dealroot, in the emails and in Telegram starts at midnight UTC rather than at your midnight.
* Better: Telegram in two steps. Paste the token of your bot, and Dealroot shows a link to it; press Start in Telegram, and the chat is found, saved and greeted by itself. In the setup and in the settings.
* Fix: the weekly message in Telegram and by email no longer gives advice about leads that were deleted. Advice older than a day is not sent.

= 1.3.4 =
* Fix: forms of Fluent Forms 6 are recognised in the browser again. Their entries were saved as a form without a form plugin and the form showed up twice on the Forms screen; now they are saved as Fluent Forms leads, with the fields Fluent Forms knows.
* Fix: the form scan recognises forms of Ninja Forms and MetForm. It listed them as forms without a form plugin, which then saved each enquiry a second time.

= 1.3.3 =
* Fix: with WooCommerce active, "Source in your forms" added nothing to the notifications of forms that are sent without reloading the page, such as Elementor Forms, Contact Form 7 or WPForms with AJAX. WooCommerce loads its emails on these requests, and Dealroot took every email for one of the shop's.
* Fix: notifications that a form plugin sends later in the background, such as Gravity Forms with background notifications switched on, now show the source too: below the email and in the {dealroot_attribution} merge tag.
* Fix: the source is no longer added a second time below a notification that already shows it through [_dealroot_attribution] in Contact Form 7 or {dealroot_attribution} in Gravity Forms.
* Fix: the conversation of a lead keeps the line breaks of the first message, e.g. of a chat.

= 1.3.2 =
* Fix: abandoned carts that a shop keeps as a post type of their own, e.g. "Abandoned orders", are no longer taken for orders.

= 1.3.1 =
* Fix: orders of a shop built into the theme are read again when the shop gives its orders statuses of its own, such as "Paid", "In preparation" or "Cancelled", the way WooCommerce does. Before, only published orders were read, so such a shop's paid orders reached Dealroot only through the purchase event in the browser, and not at all after PayPal or with cookies declined. Paid orders of the last 30 days that Dealroot missed are added once, with their dates.
* Fix: an order cancelled with the status of the shop counts as lost.
* Fix: when a shop stops confirming its paid orders from the server, orders from the purchase event no longer wait for that confirmation; after six hours they count as sales at once again.

= 1.3.0 =
* New: three more attribution models for channels. Time decay counts recent visits more, position-based counts 40% first, 40% last and 20% in between, and data-driven shares each lead by what made the difference between won and lost deals (a Markov chain over the visits of your own leads).
* New: live chats count as leads. Dealroot notices when a visitor starts a chat in Tidio, tawk.to, Crisp, LiveChat, Intercom, Drift or HubSpot chat, and saves a lead with its source when the visitor leaves an email address or phone number.
* New: data feeds for Looker Studio, Power BI and Excel. Two private addresses return your leads or daily figures by channel, source and campaign as CSV or JSON, without names, email addresses or messages.
* New: AI assistants can ask for the new attribution models; shared credit comes back with decimals.

= 1.2.0 =
* New: connect claude.ai, ChatGPT and other AI assistants with the MCP address alone. You sign in to WordPress and allow the assistant; Dealroot signs it in with OAuth, as the Model Context Protocol asks. No application password needed.
* New: the AI assistant settings list the connected assistants, each with a button to disconnect it.

= 1.1.11 =
* Fixed: an enquiry form whose name holds a word such as "order" (in German "bestellen"), e.g. "Order or ask about flowers", was taken for the shop's checkout. Its sent enquiries counted as left at the payment, so the form statistics showed it as never sent, and the tracker did not pass them on as leads. Now only a form with a payment field, or a form on the checkout page of a shop, counts as the checkout.

= 1.1.10 =
* Fixed: when your shop reports paid orders from the server, a purchase event of the browser alone no longer counts as a sale. Some checkouts send it before the payment went through, for example when the card number is incomplete. The order is kept as an enquiry with the buyer's contact and is marked as won when the shop confirms the payment.

= 1.1.9 =
* Readme: how a deal closed by phone weeks later is marked as won.

= 1.1.8 =
* Changed: the request for a review is quieter. It shows once, right after an enquiry from your site is marked as won, and at most twice in all.

= 1.1.7 =
* Improved: click anywhere in a lead row to open the lead, not only on its name.
* Fixed: the Deal box on the lead page lost its inner spacing.

= 1.1.6 =
* Elementor 4: the new Atomic Form is captured too, with every field, after Elementor's own spam checks. The Forms screen finds pages with it.

= 1.1.5 =
* The bar at the top of the Dealroot screens shows every screen again, and the admin menu lists them all, as before 1.1.0. "All features" is the last tab of the bar.

= 1.1.4 =
* Orders of shops built into a theme: when the shop cancels or refunds an order ("storniert", "cancelled", "refunded"), its deal turns lost; when the order is moved to the bin, e.g. a test order, its lead is removed from Dealroot, and counted again if the order is restored.

= 1.1.3 =
* Fix: Forms on the overview counted a checkout as left at its last field when it was paid with a button in its own frame, such as PayPal's, although the order came through. The order now turns it into a sent checkout.

= 1.1.2 =
* Fix: an order of a shop built into a theme could show up twice – once told by the server under an internal number, once by the browser under the number the buyer sees. The number in the title of the order, e.g. "BZ-2026-000148", now wins over a bare internal number, the order is read once all its fields are saved, and an order the browser reports under another number joins the order of the same buyer and amount from the last day.

= 1.1.1 =
* Fix: the tooltips of the charts in Reports and on the overview show the day and the figures again instead of code.

= 1.1.0 =
* Orders of shops built into a theme are now also saved from the server: when an order of a post type such as "Bestellungen" or "Orders" is paid, Dealroot saves it as a won deal with buyer, amount and products, also when the browser never reports the purchase (cookies declined, a tracker blocker, or a buyer who does not come back from PayPal). Number, amount, buyer and payment status are found by the names of the fields, without setup. If the browser reports the order too, both become one lead. Under Settings → Sales, a button adds the paid orders of the last 60 days that are missing.
* Google Sheets with one click: under Leads → Settings → Google Sheets, sign in with Google, and Dealroot creates a sheet in your Drive with the leads you have. Every new lead becomes a row with its source, campaign and keyword, and the row changes with its status and value. Dealroot can only open the sheets it created.
* Contact details: a field such as "Bestellnummer" (order number) is no longer taken for the phone number because its name contains "tel"; a phone field needs a value that looks like a phone number.
* Live: a Live screen left open for hours, e.g. overnight, gets a new security token by itself and keeps showing the visitors, instead of staying empty until it is opened again; a tab brought back to the front is updated at once.
* Settings: one section at a time instead of one long page – pick it on the left, and the page shows only that section. A search field finds any setting by a word of its name or explanation, e.g. "Telegram" or "consent", across all sections. Saving still saves all of them.
* Fix: a checkout of a shop without WooCommerce no longer becomes a lead when the payment fails, e.g. a card number that is incomplete, or when the buyer goes on to PayPal. A form with a payment field or widget (Stripe, PayPal, card fields), or with an address on a cart or checkout page, is a checkout: its contact is only kept for the order that may follow. The server checks this as well.
* Lead: fields the form sends by itself – the language of the page, hidden fields, IDs – are folded away under "Technical fields"; a ticked box shows as Yes and the key of a choice, e.g. client_sites, as its words.
* First steps: a link to everything Dealroot can do.
* Overview: "What to do now" at the top shows the three most important things – leads waiting for an answer, deals without an amount, and with Pro the ads that cost money without enquiries – the rest one click away.
* Empty screens lead on: Leads and Reports offer "Send a test enquiry", Live a link to open your site.
* Explanations when pointing at a channel (e.g. Direct: typed the address, a bookmark or an app like WhatsApp), at a status of a lead and at the ways of counting a lead.
* All features: a new tab under Settings with every feature as a card – what it does in one sentence, whether it is on, and a switch or a link to set it up. With Dealroot Pro, its features are listed too.
* Settings: each section in the menu shows whether it is on, off or not set up yet, e.g. "Telegram notifications – Not set up".
* Overview: plain column names with an explanation on hover or focus – "Return on ads" instead of ROAS, "Calls and chats" instead of contact clicks.
* Quick replies: only the replies you have are shown; "Add a reply" opens a new one.
* Overview: a tab of advice that warns about something gets a red dot and opens first.
* Forms on the overview: the share of visitors who left a form at a field can no longer be shown above 100 %.
* A shorter menu: six places instead of a long list – Overview, Leads, Reports, Your website, Ads and Settings. Screens that belong together are tabs of one place, e.g. Live under Leads and "Ask a question" under Reports; the counts of new leads and live visitors stay on the menu.
* Did they become customers? A few days after an enquiry, Dealroot asks on the overview whether it became a customer: one click for "Yes" with the amount, "Not yet" or "No". With the Telegram bot connected, the question also comes there with the same buttons, and the amount is a reply to the message. Asked once a week at most for each enquiry, and only for 60 days. Can be switched off under Settings → Sales.
* Fix: a few buttons and forms after the period picker on the overview, on Reports and on Leads could do nothing when they followed it on the page.

= 1.0.12 =
* WPForms: the smart tag {dealroot_attribution} keeps its line breaks in the HTML emails of WPForms, and the source is no longer added a second time below an email that already contains the tag.
* The source in notification emails, Telegram and the other notifications also shows the keyword (utm_term) of the visit.
* Form scan: the Themes Editor that WPForms shows logged-in users on the site is no longer listed as a form.
* Tested with WordPress 7.2.

= 1.0.11 =
* The number next to "Live" in the menu changes together with the live screen, and every 15 seconds on the other screens of Dealroot. A visitor who closed the page leaves that number within two seconds too.

= 1.0.10 =
* Live view: your own visits, in a browser in which you are logged in to WordPress, are marked "You", so a test is easy to tell apart from a customer, also with several tabs open.
* Live view: the buttons of all cards are on one line at the bottom.

= 1.0.9 =
* Live view: a new visitor shows within about two seconds of opening a page.
* Live view: add-ons can answer the page's report, e.g. Dealroot Pro to start showing a visitor's screen the moment you want to watch it.

= 1.0.8 =
* Live view: on a long page whose menu leads to parts of it, e.g. a one-page site with "Wedding", "Funeral" and "Contact" in the menu, the card shows the part the visitor is at, and the feed when they go to another one. It changes within about two seconds while you watch, also when the visitor only scrolls.

= 1.0.7 =
* Live view: a page that opens in a tab in the background, e.g. after a click on a link and a quick switch to another tab, reports itself once, so the visitor shows on the new page instead of disappearing.

= 1.0.6 =
* Live view: a visitor who closes the tab or leaves the site goes from the list and the count within about two seconds, instead of up to two and a half minutes. The page says so as it closes; going on to another page of the site does not count as leaving.

= 1.0.5 =
* Live view: a page a visitor opens shows within about a second while you watch; the screen updates every second.
* The limit on how often a browser may report counts per ten minutes. Before, the count went on as long as a visitor kept the site open, so after about an hour of watching the live view the reports of that visitor could be refused.

= 1.0.4 =
* Live view: a page a visitor opens shows within about three seconds, also when you opened the live screen in the middle of the visit. Before, a new page could take 15 seconds until it showed. The screen updates every two seconds.
* Live view: a page shown again with the back button reports at once.

= 1.0.3 =
* A picture of the device, computer, tablet or smartphone, next to its name: in the "Phone or computer" chart, in the list of leads, in the report and on the page of a lead.

= 1.0.2 =
* Live view: a visitor who sends a form shows as "Sent a form" with every form plugin, Contact Form 7, Elementor, WPForms and the others, and stays so on the thank-you page and the pages after. Before, only forms found on the page itself did.
* Live view: how long a visitor has been on the page they are on, also for visitors who were there before you opened the screen, counted from the moment the page opened.
* Live view: a page closed or put in the background shows within about 20 seconds while you watch, and a closed one leaves the list after about 45 seconds instead of two and a half minutes.
* Live view: the cards stay in place between updates, so a menu that is open or a button under the pointer does not flicker.
* Privacy text: the live view's report times and its session cookie dealroot_live, which tells which tab sent a form, are described.

= 1.0.1 =
* Live view: each visitor is a card with a picture of the device (computer, tablet or smartphone), what they do right now (reading, filling in a form, sent a form, or switched to another tab), the page they are on with how long they have been on it, the pages before it, where they came from and a clock of their time on the site that runs every second.
* Live view: the screen updates every three seconds instead of eight, and while you watch it a new page of a visitor shows within about a second of opening instead of after 15 seconds.
* Live view: the visitors are now at the top, above the map and the feed.

= 1.0.0 =
* Dealroot is stable: version 1.0, after 35 releases since the first one.
* The plugin is now called "Dealroot – Lead Tracking & UTM Attribution for Contact Forms", in all eight languages, so it is easier to find.

= 0.35.5 =
* Faster for the server: the small requests the tracker sends while a page is open (the visit, the live view, clicks and form statistics) load only Dealroot, not the shop, the theme and the other plugins. In a WooCommerce shop each took a second or two of the server; now it takes a fraction. Dealroot puts a small file, dealroot-light.php, in wp-content/mu-plugins for this and removes it when it is deactivated. A sent form still loads everything, so other plugins see new leads as before.
* Live view: an idle page reports every 90 seconds instead of every minute, one being read at most every 45 seconds instead of 20, and a tab in the background not at all. While you watch the live screen, pages still report every five seconds.

= 0.35.4 =
* AI assistant: when a provider does not accept your own key or model, Dealroot shows what the provider said, e.g. a wrong key, no credit or no access to the model.

= 0.35.3 =
* Forms: on a shop, a checkout counts as sent only when its order follows. A checkout sent without an order counts as left at the payment, so the completion rate of the checkout matches the orders.

= 0.35.2 =
* Dealroot's screens show only Dealroot's own notices and those of WordPress, not the notices of other plugins and themes, e.g. ads for other tools.

= 0.35.1 =
* Formidable Forms: hidden fields whose field key or label is utm_source, gclid, dealroot_channel and the like are filled when the form is sent, as with the other form plugins.

= 0.35.0 =
* Reports: a fourth model, "Every visit", shares each lead equally among the channels of all its visits with a campaign or from another website, e.g. a third each for an ad, a search and a newsletter. The tracker now keeps the last six of those visits in short.
* Once Dealroot has followed a first enquiry to a sale, or saved ten, the overview asks a single time for a review on WordPress.org. "Later" asks again in a month; under a white label it never asks.

= 0.34.0 =
* The source in your own forms: hidden fields named utm_source, utm_medium, utm_campaign, utm_term, gclid or dealroot_channel and the like are filled when a form is sent, on the server, so the source reaches any CRM your form plugin sends to. In Gravity Forms the parameter name or label counts, in WPForms the label.
* Where the lead came from can be added below the notification emails of all your forms, without changing them; emails to the visitor stay as they are. New tags: {dealroot_keyword}, {dealroot_click_id}, {dealroot_landing_page} and more.
* Without consent nothing is stored on the device, but a form sent from the landing page of an ad still gets its source from that page. New option: no cookies at all.
* MCP: Claude, ChatGPT and other AI assistants can connect to your site with an application password and answer questions about your leads, with no further plugin.
* Reports: a third model, "Both, half each", gives half of each lead to the way the visitor first came and half to the visit before the enquiry.
* For add-ons: the source of a lead can be passed without a cookie, e.g. for phone calls from a call tracker in Dealroot Pro 1.26.0.

= 0.33.1 =
* The menu and the bar of the Dealroot screens: Overview, Leads, Reports, Live, then the rest.

= 0.33.0 =
* For add-ons: the tracker tells whether it runs and the key of the browser tab, and fires dealroot:tracking when it starts; the live screen lets add-ons add actions to a visitor; deleting leads fires dealroot_leads_deleted. Dealroot Pro 1.23.0 uses them for the recordings of visits.

= 0.32.0 =
* Google Tag Manager: a new setting adds a generate_lead event to the dataLayer when a visitor sends a form, with lead_source and the form, source, medium, campaign, keyword, click ID and landing page, so tags in Google Tag Manager can use it. Works alongside GTM4WP. The source is only added once the visitor agreed to the tracking.
* "Wait for my cookie banner" now also reads Google Consent Mode v2 (ad_storage), Cookiebot, CookieYes and Complianz directly, not only the WP Consent API, and starts the moment the visitor accepts.
* The setup recommends waiting for the banner for every cookie banner it finds; the health check only warns when no banner is found.

= 0.31.4 =
* A checkout form that an order wins gets the order number and the products, and its summary and topics are the products: the checkout of a shop holds the address but not the cart, so the assistant could not tell what was bought.

= 0.31.3 =
* The icons of the sources show again in the reports: newer WordPress versions remove images embedded in style attributes, so the script now paints the icons, and the letter stays where an icon cannot be shown.

= 0.31.2 =
* Leads: when a period such as Today hides new leads from before it, the list and the board say so, with a link to all periods. "Needs your attention" on the overview opens the new leads and the won deals without an amount over all periods, as it counts them.

= 0.31.1 =
* Form analytics show only the days counted the new way, from the day of this update: the days before missed visitors without consent and forms sent by script, so they would have shown too few sent forms. The counters of the day of the update start again.

= 0.31.0 =
* Overview: the periods Today and Yesterday, compared with yesterday by the same time and with the day before.
* Overview: "Show the numbers" below the form that people give up lists every form of the week with its starts, sends and every field visitors left it at.
* Form analytics count every visitor, without cookies and without consent: only the form, the label of the field and whether it was sent. The privacy text says so.
* A form sent by script, e.g. the block checkout of WooCommerce, counts as sent when the page sends what was typed or goes to the next page right after its button.
* The board links to the enquiries put into spam.
* A lead shows the keyword of its ad click; add-ons can add more facts at the top of a lead.
* Old links of the overview keep the filters of add-ons, e.g. the person a lead belongs to.

= 0.30.0 =
* New screen Reports, with charts of the chosen period: revenue and ad costs over time, enquiries and new customers, rings of the enquiries and of the revenue by channel, which channel brings customers, when enquiries arrive in the week, how fast you answer, phone or computer, and why deals were lost.
* Above the charts: the last 7 days next to the 7 before, and this month day by day next to last month.
* Hover over a chart to see its numbers; "Show the numbers" opens the same numbers as a table.
* Each channel keeps its colour on every chart, chosen so neighbouring colours stay apart, also for colour-blind readers.
* The PDF report shows the same charts.
* Charts and figures use the currency most of your revenue comes in.
* "Ask about your leads" moved from the overview to a screen of its own, Ask, with room for the whole conversation: it grows with the page while the field stays at the bottom, and ideas what to ask or say are below.
* Topics are what people want to buy or have done. How an order is delivered, picked up or paid, e.g. "Pickup" or "Delivery", is no longer a topic, on every site and in every language; topics read before are cleaned on the update.
* "Phone or computer": the device most enquiries came from is the darkest.
* "The last 7 days" and "Revenue and ad costs": the highest column always fits its chart.
* The month card is called "Won this month" and says that it counts every deal won this month, whenever its enquiry came, while the figures at the top count the deals of the enquiries of the period.
* "Last 7 days", "Last 30 days" and "Last 90 days" are whole days: today and the days before it, the same days as on the charts, compared with as many whole days before.
* Overview: a question mark next to the cost per lead, the cost per customer, the gross profit and the profit on ad spend shows how each is counted, with your numbers.
* Security: every screen, chart and email passes its markup through wp_kses() when it is printed; the PDF report and the remembered list or board view need the nonce of the screen; the public routes of the tracker, Telegram and the sign-up check their permission in their own callback.
* For add-ons: the tracker tells at which field a visitor left a form half done, and the form statistics list the fields where visitors stop most.

= 0.29.0 =
* Reports speak plainer: the attribution switch now reads "How they first came" and "Just before writing", with one line explaining the difference.
* Each column of the overview carries a short explanation on hover, from Visits to ROAS.
* Campaigns: traffic without a campaign is grouped below the campaigns and shown by its channel, so the list no longer mixes both.
* The PDF report explains each number under its tile, notes how enquiries are counted, and leaves out empty city, country, device and browser lists.
* Board cards show the short summary of the enquiry.
* Answers written in WhatsApp or in your email program go into the conversation only once you confirm they were sent; one noted by mistake can be removed.
* "Ask about your leads" is more compact: each row of an answer fits on one line with its bar, and a title that only repeats the question is left out.
* For Pro: the list and the board can show who takes care of each lead and filter by person.
* Campaigns from an ad platform whose links name no campaign show the clicks the platform counted instead of an empty Visits column, with a tip how to add the campaign to the links.
* The groups of the settings menu stand out in yellow and larger type.
* Faster with many leads: the overview of a site with 20,000 enquiries and a year of visits loads in about half the time. Sums of past days are kept until the next day, and new indexes help the lists and the first answer.
* Fewer database queries on each page of the site: the options read there load together with the others.
* The live view asks open pages less often while nobody watches: once a minute when a page lies idle, at most every 20 seconds while it is read. The first sign of a page comes after eight seconds, so a customer clicking through a shop costs no extra requests.
* WooCommerce: the email and Telegram message about a new order go out in the background, so the customer no longer waits for them when placing the order.

= Earlier versions =
See changelog.txt in the plugin folder.
