# Domain Expiry for Grav

A site whose domain or SSL certificate has run out is offline, or behind a browser warning, for every visitor. This plugin reads both dates, shows them in the Admin and emails you before they arrive.

It works on Grav 1.7 (classic Admin) and Grav 2 (Admin2). There is nothing to register for and no key to enter.

![The report under Tools > Reports: each address, its domain's date and its certificate's](https://raw.githubusercontent.com/arabyhost/grav-plugin-domain-expiry/main/.github/report.png)

## What it does

- **A report** in **Tools > Reports**: each address you watch, when its domain expires and when its certificate does, the closest first.
- **An email before it happens**: 30, 14, 7, 3 and 1 days before a domain expires, and 7, 3 and 1 days before a certificate does. You choose the days. Each one is sent once.
- **A command** for your own scripts: `bin/plugin domain-expiry check`.

The Admin texts and the emails are in English, Arabic and French.

## Installation

```bash
bin/gpm install domain-expiry
```

Or download the [latest release](https://github.com/arabyhost/grav-plugin-domain-expiry/releases), unzip it into `user/plugins` and rename the folder to `domain-expiry`.

Then:

1. Open **Tools > Reports** in the Admin. The first visit reads the dates of this site.
2. For the emails, set up the [Email plugin](https://github.com/getgrav/grav-plugin-email) and [Grav's scheduler](https://learn.getgrav.org/2/advanced/scheduler). Run `bin/grav scheduler --run=domain-expiry` once to see that it works.

## Settings

Copy `user/plugins/domain-expiry/domain-expiry.yaml` to `user/config/plugins/domain-expiry.yaml`, or use the Admin.

```yaml
enabled: true
addresses: []                    # what to watch; empty means this site
days: [30, 14, 7, 3, 1]          # email this many days before a domain expires
certificate_days: [7, 3, 1]      # and before a certificate does
to: ''                           # who receives it; empty means the address in the Email plugin
scheduler: true                  # check every day through Grav's scheduler
scheduler_at: '15 6 * * *'
```

You can watch any address, not only this site:

```yaml
addresses:
  - example.com
  - shop.example.com
  - https://panel.example.com:8443
```

A name under a domain is enough: the plugin finds the domain it belongs to, also under endings such as `.co.uk`.

## On the command line

```bash
bin/plugin domain-expiry check
```

```text
 ----------------- ------------ ----------------------- -----------------------
  Address           Domain       Domain expires          Certificate expires
 ----------------- ------------ ----------------------- -----------------------
  docs.github.com   github.com   2027-10-09 (289 days)   2027-03-02 (68 days)
 ----------------- ------------ ----------------------- -----------------------
```

- `--mail` also sends the email, when a date reached one of your days.
- `--fail-under=14` ends with exit code 1 when a date is closer than 14 days, for a monitoring tool or a deploy script.

## Where the dates come from

The domain's date comes from its own registry over RDAP, the public protocol that replaced WHOIS. The list of registries is the one that IANA publishes, and it is kept in Grav's cache for a week. The certificate's date is read from the site itself, on a normal TLS connection.

Some registries do not publish the date. `.de`, `.eu` and a number of other country endings are among them. The report says so for those domains, and their certificate is still watched.

A date more than 60 days away is read once a week, a closer one every day. When a registry does not answer, the date it gave before stays.

## What leaves your server

- The domain's name, to the registry of its own ending, and a request for the list of registries to `data.iana.org`.
- A TLS connection to each address you watch.

Nothing is sent to the authors of this plugin or to anyone else. The dates are kept in `user/data/domain-expiry/dates.json`.

## Tests

Every change is [tested](https://github.com/arabyhost/grav-plugin-domain-expiry/actions) on real installations of Grav 1.7 (PHP 7.4 and 8.3) and Grav 2 (PHP 8.3 and 8.5): the command, the scheduler, the emails and the Admin in a browser.

## Licence

MIT. Made by [ArabyHost](https://arabyhost.com/en/), a web host and domain seller in Cairo. The same check for other tools: [Matomo](https://github.com/arabyhost/matomo-domain-expiry), and [how to do it by hand](https://arabyhost.com/en/guides/domain-expiry-monitoring/).
