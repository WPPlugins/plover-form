=== Plover Form – Block Form Builder & Workflow Automation ===
Contributors: plover
Tags: block editor, forms, contact form, workflow, automation
Stable tag: 1.0.0
Requires at least: 7.0
Tested up to: 7.2
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Block-based WordPress form builder with CPT storage, DataViews submission management, privacy controls, and visual workflow automation.

== Description ==

**Plover Form** is a block-native WordPress form builder and automation plugin built for the Block Editor and Full Site Editing (FSE). You can create forms directly inside posts or pages — every piece, from the container to individual fields and the submit button, is a real Gutenberg block. That gives you live preview, full design flexibility, and a workflow you already know. The plugin stores form structures and submissions as Custom Post Types (CPTs), and lets you automate post-submission actions with visual Flows.

### 🚀 Key Features

* **Block-Based Form Builder**: Build and insert forms directly inside posts or pages using the **Plover Form Builder** block.
* **Starter Templates & Multistep Ready**: Includes Contact, RSVP, Registration, and Multistep starters templates.
* **CPT Storage & DataViews Admin**: Store forms and submissions as Custom Post Types. Browse, filter, search, export, mark spam/read, and inspect entries in a slide-over drawer.
* **Visual Flows Automation**: Trigger post-submission workflows to automate your website.
* **Manage Runs, Tasks & Logs**: Track every flow execution under **Flows > Runs** with Timeline, Tasks (including retry counts and error details), and Logs views.

== ✨ Quick Start ==

Getting started with Plover Form is quick and straightforward.

1. Install and activate the plugin.
2. Create your first form:
   - In the Block Editor, add the Plover Form Builder block to a page or post and choose a template. A new form post is created automatically to store the form structure.
   - Or create a new form from the plugin's Forms admin screen.
3. Build your form by adding fields blocks. Every part of the form is a Gutenberg block, so you can preview and style it as you go.
4. Insert an existing form into any page or post using the Plover Form Builder block or the plugin shortcode.
5. Go to the Flows menu to automate what happens after a submission. Add a flow and select the form to trigger. Then, in the flow editor, click the plus button between the “Start” and “Finish” nodes to add nodes and build your own business logic. Finally, don't forget to publish your process to make it active.
6. View incoming submissions in the DataView-based submissions screen, where you can filter, search, and manage form submissions.
7. Check the flow run status from the Flows menu.

Need more details, screenshots, or troubleshooting tips? Visit the official documentation: [Plover Form Documentation](https://wpplover.com/docs/plover-form/).

== External Services ==

This plugin can connect to third-party services only when the corresponding integration is configured.

* Email: Uses the site's default mail system or an SMTP server configured by the administrator.
* Slack (Pro): Connects to Slack via OAuth or Incoming Webhook when the Slack integration/node is configured.
* Captcha (Pro): Connects to reCAPTCHA, hCAPTCHA, or Turnstile services when Captcha keys are configured.

== Privacy ==

Plover Form plugin collects the IP address and browser information of form submitters, you can enable or disable this feature in the plugin settings. You can also enable IP anonymization to store anonymized IP addresses.

Form submission data is stored in WordPress as a custom post type and may be sent to configured email, Slack, or Captcha services when those integrations are enabled.

Read [Privacy policy](https://wpplover.com/privacy-policy/) and [Terms & Conditions](https://wpplover.com/terms-conditions/) of our site.

== Frequently Asked Questions ==

= Where are forms and submissions stored? =

Both form structure and submitted entries are stored in Custom Post Types, keeping records native to WordPress for easier management and migration.

= Can I embed the same form with a block and a shortcode? =

Yes. Forms created inline or under **Plover Form > Forms** can be inserted with the **Plover Form Builder** block or a shortcode such as `[plover-form ref="17"]`.

= Does it support AJAX form submission without page reloads? =

Yes. Turn on **Submit without reloading** under **Plover Form > Settings** to submit via JavaScript.

= How do I troubleshoot failed emails or workflow runs? =

Open **Plover Form > Flows > Runs** and inspect the affected run across **Timeline**, **Tasks**, and **Logs** to check retry counts and error messages.


== Screenshots ==

1. Plover Form builder
2. Plover Form flow editor
3. Plover Form submissions management
4. Plover Form flow runs management

== Changelog ==

= 1.0.0 =

* Initial release of Plover Form Builder.
