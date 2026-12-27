=== Dealroot – Save Form Entries with UTM & Lead Source for Contact Form 7, WPForms, Elementor, Divi ===
Contributors: leadwon
Tags: contact form 7 database, contact form entries, utm tracking, lead source, gclid
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.9.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Saves entries from Contact Form 7, WPForms, Elementor, Divi and 20+ form plugins, and shows which ad, search or campaign brought each person.

== Description ==

Dealroot saves the entries of your forms in WordPress and shows where each person came from. Contact Form 7, WPForms Lite and the Divi contact form do not keep the messages on your site, they send an email: if it ends up in spam or is deleted, the enquiry is gone. With Dealroot every entry stays on your own site, in one list for all your forms, next to its source: UTM parameters, gclid and the other click IDs, the referrer and the landing page.

It starts working when you activate it. There is nothing to add to your forms, no account and no limit on entries. Search and filter the list, open an entry, answer it, or export everything as CSV.

**Coming from CFDB7 or Flamingo?** Dealroot finds the entries they saved in the last 12 months and takes them over with one click. Nothing is deleted there.

https://www.youtube.com/watch?v=WUpZVI_ou2I

Most small businesses know how many visitors they get, but not which of them became customers. Dealroot is ad attribution and lead tracking without a CRM: mark an entry as contacted, won or lost with its value, and see which channels earn you money. You do not need to run ads: organic search, social media, AI assistants, newsletters and referrals are tracked from the first visit.

= What you get =

* **All form entries in one place** – saved from Contact Form 7, WPForms, Elementor, Divi and 20 more, also when the notification email could not be sent, with search, filters and CSV export.
* **Leads to follow up** – an overview of what waits for an answer, every lead in a list or on a board, and a timeline from the first visit to the sale.
* **Your past year on day one** – the last 12 months from CFDB7, Flamingo, Gravity Forms, WPForms Pro, Fluent Forms, Forminator, Ninja Forms, Elementor Pro and WooCommerce, imported with one click, with the source where it is known.
* **25 form plugins and page builders** – a form scan finds every form on your site, also those built without a form plugin.
* **The source of every enquiry** – UTM parameters and click IDs of Google, Microsoft, Meta, TikTok, LinkedIn and more, the referrer and the landing page, for the first and the latest visit.
* **Reports with charts** – revenue, enquiries and customers by channel, campaign, page, form, device and city, and how fast you answer, for any period and as a PDF.
* **Phone, WhatsApp and email clicks** – counted per channel, so a call can still be credited to its ad.
* **Form analytics** – how many visitors start and send each form, and at which field the others give up. Only anonymous daily totals are stored.
* **Live view and map** – who is on your site right now, and where your visitors and leads come from.
* **AI assistant, one switch** – every enquiry summed up, sorted and checked for spam, drafts of your answers and a confirmation within a minute. Optional, see External services.
* **The source in your own forms** – hidden fields such as utm_source, gclid or dealroot_channel are filled when a form is sent, so the source reaches your CRM, and it can be added to your notification emails.
* **Telegram, Google Sheets and webhooks** – every new lead on your phone, as a row in your own Google Sheet, or in Make, Zapier, n8n or your own system.
* **WooCommerce and other shops** – paid orders become won deals with their source.
* **Offline conversions** – Google Ads fetches your won deals from your site once a day (scheduled upload). Files for Microsoft Advertising and Meta to import.
* **Google Tag Manager** – optionally a generate_lead event in the dataLayer for every sent form, with source, campaign and keyword.
* **Privacy** – first-party cookie only, or no cookie at all, optional wait for cookie consent (Google Consent Mode v2, Cookiebot, CookieYes, Complianz, the WP Consent API or your own banner), data retention and the WordPress personal data tools.

= Ask Claude or ChatGPT which ads bring customers =

Connect Claude or ChatGPT once, then ask in plain words: "Which ads brought customers last month?" or "What did the people from this campaign want?". The answers are counted from your own leads. Reading leads and reports is free.

https://www.youtube.com/watch?v=Vdjs-rMaz6U

In Claude you add Dealroot from the connector directory, in ChatGPT your site as a connector; you sign in and allow it. Its tools are WordPress abilities, so the official MCP Adapter plugin finds them too.

= Dealroot Pro =

Everything above is free and stays free. [Dealroot Pro](https://dealroot.net/pricing/) is an add-on for businesses that advertise and work with a CRM:

* **Conversions to Google Ads, Microsoft Advertising, Meta, TikTok and LinkedIn** – leads you mark as qualified or won are reported with the deal value to the platform that brought the visitor, so the ads learn which clicks become customers.
* **Recordings and a click map** – watch a visit as the visitor saw it, and see where visitors click and how far they scroll. What is typed into fields is never recorded.
* **Phone calls** – calls from CallRail, WhatConverts or any other call tracker become leads with the ad that brought them.
* **Ad spend and return on ad spend** – costs are imported from Google Ads, Microsoft Advertising and Meta every hour, for cost per lead, cost per customer and return on ad spend by campaign.
* **Profit, not only revenue** – margins per product category or the cost of goods in WooCommerce, for the profit on ad spend.
* **CRM and email marketing** – HubSpot, Pipedrive, HighLevel, monday.com, ActiveCampaign, Zendesk Sell, Insightly, Nutshell, Bitrix24, Brevo and Mailchimp, connected with one click or one key, in both directions. Any other CRM by webhook.
* **Spam filter** – sales pitches and bot submissions are put aside automatically.
* **Team and reminders** – owners, follow-up dates, reminders, and new leads in Slack or Microsoft Teams.
* **For agencies** – all client sites on one screen, white label and a monthly report for each client.

= Supported form plugins =

* Contact Form 7, WPForms, Gravity Forms, Fluent Forms, Ninja Forms, Formidable Forms, Forminator, JetFormBuilder, Everest Forms, WS Form, SureForms, MetForm, HappyForms and Jetpack Forms
* Elementor Pro, Divi, Bricks, Beaver Builder, Thrive, Kadence Blocks, Spectra and Otter Blocks
* Mailchimp for WordPress, MailPoet, Ultimate Member and the WooCommerce checkout
* Embedded HubSpot, Tally and Jotform forms with the answers; Typeform and Calendly with their source
* Any other HTML form: tick it after the form scan, or add `data-dealroot` to the form tag
* Custom code via `do_action( 'dealroot_capture', $form_id, $form_name, $fields )`

= Video tutorials =

Short how-to videos on the [Dealroot YouTube channel](https://www.youtube.com/@dealroot):

* [Ask Claude which ads bring customers](https://www.youtube.com/watch?v=Vdjs-rMaz6U)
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

The screens use the Geologica typeface by the Geologica Project Authors (SIL Open Font License 1.1). The maps use outlines of [Natural Earth](https://www.naturalearthdata.com/) (public domain). Both ship with the plugin; nothing is loaded from other servers.

== Installation ==

1. Install and activate the plugin.
2. Open **Leads → Forms** and click **Scan site**. Untick forms that are not enquiries and save.
3. Go to **Leads → Settings** and choose how to handle cookie consent.
4. Optional: click "Connect Telegram" and press Start in the Dealroot bot to get every new lead on your phone.
5. Submit one of your forms through a link such as `https://example.com/?utm_source=test&utm_medium=cpc` and open **Leads → All leads**.

== Frequently Asked Questions ==

= Does Dealroot slow down my site? =

No. The tracker is a small script that loads after the page. The requests it sends while a page is open load only Dealroot, through a small must-use plugin it puts in wp-content/mu-plugins/dealroot-light.php, so they do not wait for the shop, the theme or other plugins. Should another plugin need to see these requests, add `define( 'DEALROOT_FULL_REQUESTS', true );` to wp-config.php, or return false from the filter `dealroot_light_requests`.

= Do I need to change my forms? =

No. Dealroot reads the tracking cookie when a supported form plugin processes a submission. No hidden fields are needed.

= Do I need Google Ads or another ad account? =

No. The reports show which search engines, social networks, AI assistants, newsletters and websites bring you enquiries and customers, with or without ads. Ad accounts only matter if you want to send won deals back to them.

= How do I save Contact Form 7 entries? =

Activate Dealroot. From then on every message sent through Contact Form 7 is saved under Leads, with all its fields and with the source of the visitor, even when the email fails. Contact Form 7 itself does not store messages, so those sent before can only be shown if CFDB7 or Flamingo kept them.

= Can I move from CFDB7 or Flamingo? =

Yes. When Dealroot finds entries of the last 12 months, the overview offers to import them: date, form and all fields, and for CFDB7 the links to uploaded files. An entry both plugins saved comes in once. The entries stay where they are, and you can keep using both plugins next to Dealroot. If an entry holds hidden UTM fields or a gclid, its source is read from them; for the others the source is not known.

= Are files saved that people attach to a form? =

For Contact Form 7, Dealroot saves the name of the file, and the file itself comes with the email. If you need the files on your server, keep CFDB7 active as well.

= Which forms are saved as leads? =

Every form of a supported form plugin, unless you untick it under Leads → Forms. Other forms are saved once you tick them there after a scan. Embedded HubSpot and Tally forms are saved with the answers, Jotform forms too once you paste the address from Leads → Forms into the form's WebHooks integration. Typeform and Calendly only tell your site that a form was sent, so their leads show the source without a name. Forms of other services are listed for your information only.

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

Your existing conversions, for example form submissions counted by the Google tag, cannot receive uploaded sales, so you create one more conversion of the type "Import → Track conversions from clicks". Leads → Settings → Sales shows each step and the name to paste, for Google Ads and for Microsoft Advertising. Then copy the file address shown there and add it in Google Ads under Goals → Conversions → Uploads → Schedules, with HTTPS as the source: Google Ads fetches your won deals every day by itself. You can also download the file under **Export** on the Leads screen and upload it by hand. Dealroot Pro reports qualified leads and won deals right away through the Google Ads API, with keywords and ad spend.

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

In Claude, add Dealroot from the connector directory (claude.ai/directory/connectors/dealroot), enter the address of your site, sign in to WordPress and allow it. For a custom connector, copy the MCP address from Dealroot → Settings → AI assistant: in claude.ai, open Customize → Connectors, click + → Add custom connector and paste it; in ChatGPT, add it as a connector in developer mode. You sign in to WordPress, allow the assistant, and it can answer questions about your leads. Your site needs https and pretty permalinks. You can disconnect an assistant on the same settings screen.

== External services ==

Dealroot stores leads, visits and contact clicks in your WordPress database. Nothing is sent anywhere unless you turn on one of the features below.

= AI assistants (MCP) =

When you connect an AI assistant such as Claude or ChatGPT, it receives the leads and reports it asks for, with the rights of the WordPress user who allowed it. If an assistant identifies itself with an address of its own, Dealroot loads that document from the assistant's website, e.g. claude.ai, to show its name and check where to send you back.

From the Claude connector directory, Claude reaches your site through Dealroot Cloud (cloud.dealroot.net), which passes on questions and answers without storing them. It keeps the address of your site and its access tokens, sealed, until you disconnect. The terms and privacy policy of the assistant apply, e.g. [Anthropic](https://www.anthropic.com/legal/privacy), [OpenAI](https://openai.com/policies/privacy-policy/).

= Telegram =

When you connect Telegram under Leads → Settings, your site uses the Telegram Bot API (api.telegram.org) with the bot token you enter. Each new lead is sent to the chat you choose with its name, email address, phone number, form, source and message; "Send test message" sends a sample. Your site sets itself as the webhook of the bot, so Telegram passes on what you write or press in that chat: buttons, replies, forwarded chats and voice messages. Voice messages and forwarded files are downloaded from api.telegram.org to read them, see "Dealroot AI assistant". Telegram's [terms of service](https://telegram.org/tos) and [privacy policy](https://telegram.org/privacy) apply.

With "Connect Telegram" (the Dealroot bot instead of your own), the same messages, button presses, replies and files go through Dealroot Cloud (cloud.dealroot.net), which passes them only between your site and the chat that pressed Start. It does not store or log texts; for up to 90 days it keeps which chat belongs to your site and which messages your site sent. Disconnecting removes both. For the voice report, the text of the week (counts, channel names and advice, no names or contact details of leads) is read aloud on Dealroot's own server; neither text nor audio is stored.

= Speak instead of typing (optional) =

When a visitor uses the microphone button of a form, the recording (at most a minute) is sent from your site to Dealroot Cloud (cloud.dealroot.net) with the labels of the form's fields and the language of the page, and written down on Dealroot's own server. Email addresses and phone numbers are taken out before a language model sorts the words into the fields. Neither recording nor text is stored.

= Compare, anonymously (optional) =

Once a week, a few figures of the last 90 days go to Dealroot Cloud (cloud.dealroot.net) with the industry, country and currency you chose: enquiries per month, the time to the first answer, the shares answered within an hour and won, the typical order value and the share of each channel. No lead, name, address or text is sent. They are deleted after 90 days without an update, when you stop taking part, or when the site is removed.

= Jotform =

Only for forms you embed from Jotform yourself. When you paste the address shown under Leads → Forms into a form at Jotform, Jotform sends each submission of that form to your site: the answers, the form's title and the IP address of the visitor, which is used to find the visit it belongs to and is not stored. Dealroot sends nothing to Jotform. Jotform's [terms](https://www.jotform.com/terms/) and [privacy policy](https://www.jotform.com/privacy/) apply.

= Webhook =

When you enter a webhook URL under Leads → Settings, every new lead, every status change and the test lead are posted to that URL with the contact details, the fields sent and the source. You choose the service, e.g. Make, Zapier or n8n, and its own terms and privacy policy apply.

= Google Sheets =

Only when you click "Connect Google Sheets" under Leads → Settings, your site signs up at Dealroot Cloud (https://cloud.dealroot.net), see "Dealroot AI assistant", and you sign in to Google through it. The only permission asked for is drive.file: the plugin can open only the sheets it created. Your site gets a short-lived access token and sends the leads to the Google Sheets API (sheets.googleapis.com) itself: every lead that is not spam, and its changes, with contact details, form, status, value, source, landing page and the fields sent. No lead passes through Dealroot Cloud. Google's [terms](https://policies.google.com/terms) and [privacy policy](https://policies.google.com/privacy) apply, and the [Dealroot privacy policy](https://dealroot.net/privacy-policy/) to Dealroot Cloud.

= Website icons =

Only when you turn on "Website icons" under Leads → Settings → Privacy, or click "Show website icons" below the sources report, your server loads the icon of each website in that report from the website itself, e.g. https://google.com/favicon.ico, and keeps it for a month. The request contains no data about your site, its visitors or its users. The terms and privacy policy of each website apply.

= Dealroot AI assistant (optional) =

Only when you turn on the AI assistant under Leads → Settings, your site signs up once at Dealroot Cloud (https://cloud.dealroot.net), the service of the makers of this plugin in the European Union, which fetches a one-time proof from your site's address. Texts are then sent only for a feature you use:

* each new enquiry with the form name, your site's language and the topics used before, for its summary, topics and kind, and for the confirmation email if you turn it on;
* for "Write with AI" and "Translate", the enquiry with the person's name, your name, your site's name and your quick replies, or the text to translate;
* a question about your leads with the questions before it, your site's name and address, the names of your channels, topics and forms, a few totals, and for orders the names of recent leads;
* a chat, text file, email or voice message you forward in Telegram or record in the plugin;
* once a week, the summaries of enquiries and the figures of "Your week in short"; with Dealroot Pro, the texts of its own AI features.

Email addresses, phone numbers and consent fields are left out, and contact details in a text are removed before a language model sees it. The text goes to Mistral AI (Paris, France), running in the European Union, or to a model on Dealroot's own server; voice messages are written down on that server. Dealroot Cloud does not store or log texts, audio or answers, and they are not used for training. Mistral AI's [commercial terms](https://legal.mistral.ai/terms/commercial-terms-of-service) and [privacy policy](https://legal.mistral.ai/terms/privacy-policy) apply.

With Dealroot Pro you can enter your own API key instead. It is kept encrypted at Dealroot Cloud, and the texts go through it to that provider under your contract: [OpenAI](https://openai.com/policies/) ([privacy](https://openai.com/policies/privacy-policy/)), [Google Gemini API](https://ai.google.dev/gemini-api/terms) ([privacy](https://policies.google.com/privacy)), [Anthropic](https://www.anthropic.com/legal/commercial-terms) ([privacy](https://www.anthropic.com/legal/privacy)) or Mistral AI.

Turning the assistant off removes the sign-up. Dealroot Cloud [terms](https://dealroot.net/terms/) and [privacy policy](https://dealroot.net/privacy-policy/).

= City databases (optional) =

Only when you turn on "Cities of visitors" under Leads → Settings → Tracking, your server downloads location files into wp-content/uploads/dealroot, and the city of each visitor or lead is looked up on your own server. Turning the setting off deletes them. The downloads contain no data about your site or its visitors.

* The free IP to City Lite database of [DB-IP](https://db-ip.com) (https://download.db-ip.com/free/), right away and then monthly, under [Creative Commons Attribution 4.0](https://creativecommons.org/licenses/by/4.0/); DB-IP's [privacy policy](https://db-ip.com/privacy.php) applies.
* The postcode list of your site's country from [GeoNames](https://www.geonames.org) (https://download.geonames.org/export/zip/) and of the countries of your leads, renewed every three months, under [Creative Commons Attribution 4.0](https://creativecommons.org/licenses/by/4.0/).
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

= 1.9.0 =
* New: take over your entries from CFDB7. If the plugin saved messages of Contact Form 7 in the last 12 months, the overview offers to import them with one click: date, form, all fields and the links to uploaded files. Hidden UTM fields and a gclid become the source. It works after CFDB7 was switched off too, and an entry that Flamingo also saved comes in once.
* Fix: a file sent with Contact Form 7 was shown on the lead as a long row of letters and digits. Now you see the name of the file.

= 1.8.0 =
* New: Jotform. Forms you embed from Jotform become leads with the answers and with the source of the visit: the ad, the campaign, the search or the website that brought the visitor. Scan your site under Leads → Forms, then paste the address shown there into the form at Jotform under Settings → Integrations → WebHooks. The form needs no hidden fields, and it also works when the form opens a thank-you page of your own.

= 1.7.5 =
* New: a link to the support forum below every Dealroot screen and on the plugins screen. Ask there when something is unclear or does not work; the developer answers.

= 1.7.4 =
* Spam filter: automated sales messages written by AI bots go to Spam, e.g. "I'm Ron, Acme's AI sales assistant … Open to a 20-minute call? Reply \"human\" …". Only a sender who introduces itself as an AI writing for a company and also asks for a short call, a booking link or a reply "human" counts; an enquiry about an AI assistant, or from a visitor who clicked one of your ads, never does. As always, the reason is on the lead and "Not spam" lets the sender through from then on.

= 1.7.3 =
* New: Dealroot is in the Claude connector directory. Under Settings → AI assistant, "Open in the Claude directory" adds it to Claude; you enter your site's address, sign in and allow it.

= 1.7.2 =
* Fix: Google Sheets. A lead marked as spam leaves the sheet and comes back when it is no longer spam. Rows of leads deleted in WordPress, also by the retention period, are cleared from the sheet, including rows left over while Google could not be reached.

= 1.7.1 =
* AI assistants: every tool also carries its title as an annotation, as connector directories ask.

= 1.7.0 =
* New: enquiries said instead of typed. With "Speak instead of typing" on, every enquiry form gets a microphone button. Visitors say what they need, for example "I am Anna Müller, I need a bridal bouquet for 12 May, my number is …", and name, email, phone and message fill themselves in, in any form plugin and any language. They check the fields and send the form as usual. Nothing is filled into a field that already holds something, and consent boxes are never ticked.

= 1.6.1 =
* New: you and similar businesses. On the overview, choose your industry and country and see every week how fast you answer, how many enquiries become customers and your typical order value next to the middle of businesses like yours. Anonymous and only with your consent: only figures leave the site, others are only shown as the middle of at least five, and one click ends it and deletes your figures. The voice report names the clearest gap.

= 1.6.0 =
* New: Telegram with one click. "Connect Telegram" opens the Dealroot bot; press Start there and new leads arrive in your Telegram, with all buttons, replies and voice messages. No bot of your own and no token to copy. A bot of your own still works and takes precedence.
* New: the week as a voice message. On Monday, after the week in a few sentences, Telegram gets the same week read aloud: enquiries, sales, the channels that paid off and the ones that did not, who waits for an answer and what to do next. With the AI assistant on; "Send the week as a voice message" tries it right away.

= 1.5.0 =
* New: start with the past year. Dealroot finds the entries of the last 12 months in Flamingo (Contact Form 7), Gravity Forms, WPForms, Fluent Forms, Forminator, Ninja Forms and Elementor Pro, and the paid WooCommerce orders, and imports them with one click. Their source is kept where the entry tells it (hidden UTM fields, a gclid, the address of the page; for orders what WooCommerce recorded), so the reports show a year on the first day. Nobody is notified and nothing is sent to ad platforms.
* New: log-in, registration, forgotten-password and coupon forms are recognised in any theme or plugin, by their fields and button, and never saved as leads. Such leads saved by earlier versions are moved to Spam once, with the reason.

= 1.4.3 =
* Tweak: shorter plugin name, so it shows whole in search results.

= 1.4.2 =
* New: the overview shows what people searched for in Google, with the leads, sales and revenue of each search.

= 1.4.1 =
* New: "Search query" tab in the reports — what people typed into Google before they came, from the ad keyword, Google Ads searches (Pro) and Search Console.

= 1.4.0 =
* New: what people searched for in Google. Connect Search Console once, and every lead from Google search gets the searches that brought clicks to its landing page on the day of its visit; when there was one, it is what the person typed.
* New: the spam filter is free now. Without a captcha, sales pitches, link lists, disposable addresses and names of random letters go to Spam, with the reasons on the lead. Take a lead out of Spam, and its sender gets through from then on. Own words that are always spam.
* New: new leads in WhatsApp and Signal, like in Telegram, through the free CallMeBot service, with a test button.
* New: emails about new enquiries by source, e.g. the leads of Google Ads to the person who runs the ads.
* New: Google Sheets works both ways. Changes and deletions in WordPress change the sheet; what your team changes in the sheet (name, email, phone, status, value, currency) comes back within five minutes, and a deleted row deletes its lead (can be turned off). The status column becomes a list to choose from.
* New: every lead has a source. A lead without the tracking cookie takes the source WooCommerce recorded with its order, or counts as direct, as analytics tools count visits of unknown origin; the lead says why. Older leads get it too.

= 1.3.11 =
* Fix: exported CSV files are named with the date of the site, not the UTC date.
* Fix: a won lead with its amount no longer asks to set the status to Won and enter the amount.

= 1.3.10 =
* Fix: new texts showed in English, e.g. "More" in the top bar, because the language packs of WordPress.org lag behind. The translations that come with the plugin now go first.

= 1.3.9 =
* Fix: return on ad spend on the overview counts only what the customers who came through an ad bought for, as the month card of Pro does, not all revenue. Below it: what the ads cost and what they brought.
* Fix: “Your week in short” writes its advice again when a lead is added or won, instead of showing advice about numbers that are out of date.

= 1.3.8 =
* Fix: times and days in Dealroot follow the real clock of your business. Many sites never set a time zone in WordPress and run on UTC, so an enquiry sent at 9:15 showed as 7:15 and "yesterday" ended in the middle of the night. When the site has no time zone of its own, Dealroot now takes the one of your browser the first time you open it. The WordPress setting stays as it is.
* New: the live screen shows which device each visitor uses, with a small picture and its name: iPhone, iPad, Galaxy S24, Pixel 8, Mac, Windows PC and so on, instead of only smartphone or computer.

= 1.3.7 =
* Fix: the bar at the top no longer hides its last screens off the right edge when their names are longer, as in Ukrainian or German, or the window is narrow. What does not fit goes into a "More" menu at the end of the bar; the screen you are on always stays in sight.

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

= Earlier versions =

The complete list is in [changelog.txt](https://plugins.svn.wordpress.org/dealroot/trunk/changelog.txt).
