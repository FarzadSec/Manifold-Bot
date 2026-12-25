# Manifold Bot

A Telegram bot that sells and manages VPN subscriptions, built for the
[Manifold](https://github.com/FarzadSec/Manifold) panel: one panel for V2Ray (Xray),
WireGuard, OpenVPN and L2TP/IPsec.

Customers buy, pay, receive their connection details and manage their service in the bot.
Admins set what each plan creates and hands out, and the bot follows it for every sale.

## Contents

- [What it does](#what-it-does)
- [Install](#install)
- [Moving from Mirza Bot](#moving-from-mirza-bot)
- [Connecting a Manifold panel](#connecting-a-manifold-panel)
- [Sale profiles](#sale-profiles)
- [What the customer receives](#what-the-customer-receives)
- [Appearance: animated emoji and button colours](#appearance-animated-emoji-and-button-colours)
- [Growth centre](#growth-centre)
- [Texts](#texts)
- [Management command](#management-command)
- [Development](#development)
- [License](#license)

## What it does

- **Manifold panel type.** The bot talks to Manifold's API with a scoped token: creating,
  reading, renewing, adding volume or time, resetting usage, switching on and off,
  changing links and deleting accounts.
- **Sale profiles.** A panel has defaults and each product can change them: locations,
  protocols or fixed inbounds, how many accounts one purchase makes, per-account limits,
  how volume is shared, and what is delivered.
- **Multi-account plans.** A "WireGuard for two" plan makes two accounts, so each person
  gets their own WireGuard config and OpenVPN/L2TP login. Renewals, add-ons, link changes
  and deletions apply to every account of the service.
- **Short delivery per protocol.** OpenVPN `.ovpn` files with their login, WireGuard
  `.conf` files, then one message: L2TP/IPsec values, the subscription link and username to
  copy, and a one-tap sign-in link for the DT Connect app. QR codes and V2Ray links are
  opt-in, and every block of the message is a template edited from the bot.
- **Plans by protocol family.** V2Ray, WireGuard, OpenVPN and L2TP are switched on and off
  per plan, so an OpenVPN/L2TP/WireGuard plan never gets a V2Ray config.
- **Limits asked with the product.** A new Manifold product asks its simultaneous users,
  IP limit, HWID limit and speed right after its volume and time.
- **Animated emoji and coloured buttons** across the whole bot from one imported emoji pack.
- **Rewritten customer texts** in Persian, short and consistent, still editable from the bot.
- **Growth centre:** reminders in steps, end-of-service and win-back messages, test
  follow-ups with personal codes, referral gifts on the first purchase, renewal commission
  and cashback tiers, outage compensation, custom payment gateways, broadcast audiences with
  preview, advertising links and statistics.
- **The other panel types stay.** Marzban, PasarGuard, Marzneshin, 3x-ui, Hiddify,
  Rebecca, Nexora, WGDashboard, WG-Mate, MikroTik, IBSng, Mirza Agent and manual sale keep
  working, so services on older panels are served while they move to Manifold.
- Everything else of the base bot: payment gateways, wallet, discounts and gift codes,
  referrals, agents with their own bots, the web admin panel, the Mini App, backups and
  reminders.

## Install

On an Ubuntu 22.04/24.04 or Debian 12/13 server with a domain pointed at it:

```bash
bash <(curl -fsSL https://raw.githubusercontent.com/FarzadSec/Manifold-Bot/main/install.sh)
```

The script asks for the bot token, the admin's Telegram id, the domain and database
names, then installs Apache, PHP, MySQL, a Let's Encrypt certificate, the bot and its
cron jobs, and sets the webhook. Afterwards `manifold-bot` opens its menu.

The server may already run other things (3x-ui, WGDashboard, PostgreSQL, a stopped
nginx…) as long as ports 80 and 443 and the MySQL server are left to the bot. Before
changing anything the installer checks this and lists what stays untouched; when it
refuses, it names the conflict and the change that clears it, and nothing has been
removed. Certificates that renew on port 80 (3x-ui and other panels through acme.sh,
certbot certificates) get hooks that pause Apache for the few seconds of a renewal, on
install and on every update.

While the repository is private, give the script a GitHub token that can read it
(a fine-grained token with "Contents: read" on this repository):

```bash
export MANIFOLD_BOT_GITHUB_TOKEN=github_pat_xxx
bash <(curl -fsSL -H "Authorization: Bearer $MANIFOLD_BOT_GITHUB_TOKEN" \
  -H "Accept: application/vnd.github.raw" \
  "https://api.github.com/repos/FarzadSec/Manifold-Bot/contents/install.sh?ref=main")
```

and save it for later updates with `manifold-bot token github_pat_xxx`.

New installs live in `/var/www/html/manifoldbot`.

Port 80 only answers certificate checks and sends everything else to https. phpMyAdmin is
not open to the internet, on new servers and after an update alike; open it through SSH from
your own computer (the installer and `manifold-bot` → Help show the line for your server):

```bash
ssh -L 8080:127.0.0.2:80 root@SERVER
```

then `http://localhost:8080/phpmyadmin`, with the database user and password in `config.php`.

On a web host without this script, open `https://<bot domain>/table.php` once after replacing
the files with a newer hosting bundle and enter the bot token: it brings the database tables
up to date.

## Moving from Mirza Bot

On a server that runs Mirza Bot, choose **7. Migrate from Mirza Bot** in the menu, or run
`manifold-bot migrate`. It:

1. backs up the database (`mysqldump`) and the bot folder to
   `/root/manifold-bot-backups/mirza-<date>/`, and stops if either backup fails;
2. replaces the code in the existing folder with Manifold Bot, keeping `config.php`
   (token, domain, database user), the texts edited from the bot, the QR background and
   agent bots;
3. migrates the database in place: tables and columns are added, nothing is deleted;
4. leaves the domain, webhook, cron jobs and Mini App address as they were.

Customers, wallets, invoices, products and services carry over. Services stay on their
current panels until you move them: import the old panel's users into Manifold (Manifold
keeps their names and subscription links), then switch the bot's panel to Manifold.

## Connecting a Manifold panel

1. In Manifold, create an API token: **Settings → API Tokens → New token** (admin scope),
   or on the panel's server `manifold setting -getApiToken -tokenName bot`.
2. In the bot: **Admin → Add panel → Manifold**, then send the panel's name, its address
   with the base path (`https://panel.example.com:2053/mpanel`) and the token.

The bot checks the address and token before saving the panel, then shows the inbounds and
locations it found. It also checks the panel's certificate, for every panel type: one from a
public authority needs nothing, also when it is renewed (the panel has to send the full
chain); for any other (self-signed, expired) the bot shows its SHA-256 fingerprint and connects once you confirm it, and refuses a
different one later until you confirm that. Panels added before this check existed go on: their
certificate is saved on the first connection and the bot tells you. Optional: define **App → Locations** in Manifold (Germany, Netherlands…)
to sell by location; each location gathers inbounds of any server and protocol.

## Sale profiles

Open a Manifold panel in **Admin → Manage panel** and press **🧩 Sale and delivery profile**
for the panel's defaults, or open a product and press **🧩 Manifold settings** for that
product. A product only stores what it changes.

| Setting | Meaning |
|---|---|
| Locations | Manifold app locations whose inbounds are used; "All" = every inbound |
| Plan content | V2Ray / WireGuard / OpenVPN / L2TP, each on or off (buttons on the page); "OpenVPN · L2TP · WireGuard only" leaves V2Ray out |
| Protocols (detail) | Single protocols inside those families, each on or off |
| Fixed inbounds | Exactly these inbounds, ignoring locations and protocols |
| Accounts per purchase | 1–20; a plan for two people is 2 |
| Volume | Each account gets the plan's whole volume, or the volume is shared out |
| Simultaneous IPs | V2Ray inbounds, per account (`limitIp`) |
| Simultaneous users | OpenVPN, L2TP and WireGuard together, per account (`userLimit`; WireGuard from Manifold 0.23) |
| Devices | Devices that may fetch the subscription or sign in to the app (`limitHwid`) |
| Speed | Mbps in each direction |
| Panel group | Group name the accounts get in Manifold |
| App name | The app the delivery names (default DT Connect) |
| App download page | A `https://` link shown as a button under the delivery message; empty, no button |
| Delivery | Which of the items below the customer receives |

The page shows how many inbounds of each family a purchase gets right now, and warns when a
family of the plan has no enabled inbound or its delivery is switched off.

A new product on a Manifold panel (or on "/all" when there is one) asks, right after its
volume and time: simultaneous users (OpenVPN, L2TP and WireGuard together, single user = 1), IP limit (V2Ray),
HWID limit (devices for the subscription and the app) and speed. "⏭ Same as the panel"
leaves one to the panel, "⏩ The rest as the panel" skips the remaining ones. The answers
are the product's own settings and can be changed later on its page.

Inbounds are picked at purchase time, so an inbound added to a location later is part of
new purchases without editing products, and a renewal attaches the service to inbounds
its plan gained since it was sold. **👁 Preview a purchase** lists what a purchase would
create right now.

Examples:

- *OpenVPN, L2TP and WireGuard, no V2Ray:* plan content = V2Ray off.
- *WireGuard for two:* plan content = WireGuard only, accounts = 2, volume = whole for each.
- *Unlimited, every protocol and location, for the app:* locations = All, protocols = All,
  accounts = 1, delivery = everything.
- *50 GB V2Ray for a family of three:* protocols = VLESS/VMess/Trojan, accounts = 3,
  volume = shared, devices = 2.

## What the customer receives

After a purchase (or a test account, a renewal, a link change, a location change, or
"📥 Get configs"), for each account:

1. its OpenVPN `.ovpn` file, with `username` and `password` under it;
2. its WireGuard `.conf` file (and, if chosen, a QR code for the phone app), rendered the
   same way as Manifold's own config pack;
3. one message: a header (plan, duration, volume; first account only), L2TP/IPsec
   `server`, `username`, `password` and `psk`, the subscription link and the username in
   monospace (a tap copies them), and under it the green button **Sign in to DT Connect
   automatically**: an https link to the bot's `manifold/open.php`, which hands
   `dtconnect://login?sub=…&user=…` to the app, since Telegram only makes http(s) links
   clickable.

A plan with several locations (Manifold 0.21+) sends one OpenVPN and one WireGuard file,
from the location set as **📄 Main file location** (default: the first), named after it
(`Germany.ovpn`, `Germany-WG.conf`), with a button under each file to the panel's page of
every location: `<subscription link>/openvpn` and `<subscription link>/wireguard`. L2TP
lists every location's server once, with one login. An older panel without those pages
gets every file, as before.

The pre-invoice of a Manifold plan lists its locations, protocol families and
simultaneous users. Every button the bot shows, inline and reply keyboard, is coloured
by what it does (Bot API 9.4 `style`): pay, confirm, buy, renew and the app green; delete
and cancel red; the rest blue. The switch is in **🎨 Appearance**.

Optional, from the sale profile: the subscription QR code (it then carries the message as
its caption), the app sign-in QR code, the V2Ray links as text, WireGuard QR codes. The
subscription link is shown for proxy apps only when the plan has V2Ray inbounds; without
them it is still shown for the app's sign-in.

### Delivery templates

**🧩 Sale and delivery profile → 📝 Delivery templates** lists every block of the message
(header, user number, under the OpenVPN file, under the WireGuard file, L2TP with and
without IPsec, subscription link, username, app sign-in link, the QR captions and the
V2Ray links). Each block shows its text, its placeholders (`{username}`, `{password}`,
`{server}`, `{psk}`, `{url}`, `{link}`, …) and a sample; a new text can be formatted with
Telegram's own tools or written as HTML, and Telegram checks it before it is saved. An
empty block is left out. **👁 Full delivery sample** sends the whole delivery with made-up
values. Templates are kept per language in the `config` table (scope `mftpl`).

## Appearance: animated emoji and button colours

**Admin → 🎨 Appearance and animated emoji**:

- **📥 Import a pack:** send a `https://t.me/addemoji/NAME` link. Each emoji of the pack
  replaces the plain emoji Telegram lists for it, everywhere in the bot's messages and at
  the start of its buttons. No text needs editing.
- **✨ Telegram's own emoji:** Telegram's animated topic icons, available to every bot.
- **➕ Add single emoji:** send a message with premium emoji to pick them one by one.
- Switches for buttons, messages and button colours (pay/confirm green, delete red, buy blue).

Telegram shows a bot's custom emoji only when the bot's owner has Telegram Premium (or the
bot has a Fragment username). Without it the bot sends the plain emoji by itself.

## Growth centre

**Admin → 🚀 Growth centre.** Every section has defaults and is switched on and off there.

| Section | What it does |
|---|---|
| ⏰ Reminders, end of service and win-back | Data and time reminders in steps (default 2 GB / 0.5 GB and 3 days / 1 day / 6 hours), each once per period; a message with a renew button when a service runs out and again 24 hours later; a buy button on the "deleted" message; "come back" messages 3 and 10 days after a deletion, optionally with a personal code; a "not connected yet?" message with the setup guide 24 hours after a purchase that never connected |
| 🎁 Test account follow-up | 24 hours after a test ends, people who did not buy get a follow-up with a personal code (default 10%, valid 48 hours, usable only by them) |
| 👥 Referrals and commission | The referral gift is paid on the friend's first purchase (to the inviter and the friend), not on joining; commission on the friend's renewals |
| 💸 Tiered renewal cashback | `1:3,3:5,6:10`: the cashback rises with the number of renewals |
| 🛠 Automatic outage compensation | A panel down longer than 30 minutes: its live services get the lost time (Manifold to the minute, other panels in whole days) and customers are told |
| 🧾 Sales and renewal rules | Renew only when N days or N GB are left; a one-time gift for joining the channels; the "Add to Happ" button on delivery |
| 💼 Telegram Business | Answers people who write to the owner's own account with a button to the bot |
| 📈 Advertising links | A link per ad (`?start=ad_x`) with visits, new users, buyers and revenue |
| 📊 Statistics | Today / 7 / 30 days, top buyers, top chargers, largest balances; also in the nightly report |
| 🏦 Custom payment gateways | Any number of gateways with instructions (text, photo or file), amount range, own cashback and display rules; receipt as photo or file, confirmed like card-to-card. Display rules (N payments, N days of membership) for the built-in gateways too |
| 🧦 Proxy to panels | A SOCKS5/HTTP proxy for reaching each Manifold panel |

Broadcasts (**📣 Messaging**) reach real customers only (no test-only users) and can go to
people with a live service, people who stopped renewing, people who tested but never
bought, and services that never connected; every broadcast is previewed with its number of
recipients before it starts.

## Texts

The customer texts are rewritten in `manifold/lang/fa.texts.php`, over the base bot's
`lang/fa.php`. The Manifold pages and delivery messages are in `manifold/lang/fa.php` and
`manifold/lang/en.php`. Admins can still change any text from the bot (**📝 Edit bot texts**)
or the web panel; those edits win over the files.

## Management command

```
manifold-bot              menu
manifold-bot install      install (flags: --token --admin --domain --version --channel)
manifold-bot update       update to a release or the main branch
manifold-bot migrate      move a Mirza Bot server onto Manifold Bot
manifold-bot backup       send a database backup to Telegram
manifold-bot import       import a database backup
manifold-bot renew        renew the domain's certificate
manifold-bot update-php   upgrade PHP to the required version
manifold-bot token <t>    save a GitHub token for a private repository
manifold-bot remove       remove the bot
```

## Development

- `main` is the product branch; `upstream-main` follows the base project and is merged
  into `main`.
- New code goes in `manifold/` and the Manifold panel files; edits to the base project's
  files stay small hooks, so merges stay cheap.
- `php tests/run.php` runs the unit tests; CI lints every PHP file and checks the installer.
- `tests/integration/run.sh` runs the bot end to end against MariaDB/MySQL, a fake Bot API
  and a fake Manifold panel (purchase, reminders, broadcasts, follow-ups, referral, outages,
  gateways…). `tests/lint.sh` also fails on compile-time deprecations
  (`PHP_LINT=<php 8.4 binary> tests/lint.sh`).
- `tests/installer.sh` checks the installer's helpers, `tests/apache.sh` the Apache sites it
  writes and the `.htaccess` rules against a real Apache.
- `$telegram_api_base` in `config.php` points the bot at a self-hosted Bot API server;
  updates relayed by one are checked by the webhook secret instead of Telegram's addresses.
- A release is cut by changing `version` on `main`: the release workflow publishes that
  version with the hosting bundle when no such release exists, and the installer's
  *Automatic* choice then installs it.

## License

AGPL-3.0, see [LICENSE](LICENSE). Manifold Bot is a fork of
[Mirza Bot](https://github.com/mahdiMGF2/mirzabot); see [NOTICE](NOTICE).
