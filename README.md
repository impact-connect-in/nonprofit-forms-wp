<p align="center">
  <img src="https://raw.githubusercontent.com/impact-connect-in/.github/main/assets/forms-banner.png" alt="Nonprofit Forms. Simple, spam-free forms for nonprofits." width="100%">
</p>

<p align="center">
  <a href="https://wordpress.org/plugins/nonprofit-forms/"><img alt="WordPress.org" src="https://img.shields.io/badge/WordPress.org-live-0E6B45?style=for-the-badge&logo=wordpress&logoColor=white"></a>
  <img alt="Licence" src="https://img.shields.io/badge/licence-GPL--2.0--or--later-0E6B45?style=for-the-badge">
  <img alt="Version" src="https://img.shields.io/badge/version-0.2.7-0E6B45?style=for-the-badge">
  <img alt="PHP" src="https://img.shields.io/badge/PHP-7.4%2B-0E6B45?style=for-the-badge">
  <img alt="Price" src="https://img.shields.io/badge/price-free-0E6B45?style=for-the-badge">
</p>

## What it is

A small WordPress plugin for enquiry, volunteer and beneficiary forms. It keeps spam out without Google or any outside service, and it does not track your visitors.

Made for Indian nonprofits. Free for everyone.

## Why use it

- **No spam, no CAPTCHA.** Spam checks run on your own server. Nothing loads from Google or Cloudflare.
- **No trackers.** No cookies. No IP address stored.
- **Works on any phone.** The form also works with JavaScript turned off.
- **Start in one click.** Ready templates for enquiry, volunteer and beneficiary forms.
- **Entries you can use.** See them in WordPress and download a CSV that opens correctly in Excel, Hindi and other Indian scripts included.
- **India address picker.** State, district, town and PIN code in one clear set of fields.
- **Easy to style.** Pick colours and shapes in the block editor. A contrast check warns you when text is hard to read.
- **Privacy first.** Old entries delete themselves after the time you choose. Works with WordPress data export and erase. Built with India's DPDP Act in mind. It helps; it is not legal advice.

## Install

1. In WordPress, go to **Plugins > Add New** and search for **Nonprofit Forms**. Install and activate.
   Or download this repo as a zip, and upload it under **Plugins > Add New > Upload Plugin**. Use the `nonprofit-forms` folder.
2. Go to **Nonprofit Forms > Add new**. Build your form and publish.
3. Add it to a page with the **Nonprofit Form** block, or paste the shortcode:

```
[nonprofit_form id="123"]
```

## For developers

| Hook | Use it to |
|---|---|
| `npfrm_field_types` (filter) | Add your own field types |
| `npfrm_spam_reason`, `npfrm_max_links`, `npfrm_rate_limit` (filters) | Tune the spam checks |
| `npfrm_notification` (filter) | Change the notification email |
| `npfrm_submitted` (action) | Run code after a clean submission |

## Good to know

- No file uploads or payments yet. For donations, see [Nonprofit Donations](https://github.com/impact-connect-in/nonprofit-donations-wp).
- If a visitor makes a mistake, they fill the form again. Answers are not kept for re-display, on purpose.

## Help and ideas

- Found a bug or have an idea? [Open an issue](https://github.com/impact-connect-in/nonprofit-forms-wp/issues/new/choose).
- Want to send a fix? Read [CONTRIBUTING](https://github.com/impact-connect-in/.github/blob/main/CONTRIBUTING.md).
- Full change list: see the Changelog in [`readme.txt`](nonprofit-forms/readme.txt).

## Licence

GPL-2.0-or-later. See [LICENSE](LICENSE).

Part of [Impact Connect](https://github.com/impact-connect-in). Free tools for Indian nonprofits. Started by Santosh.
