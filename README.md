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
- **Delivery per protocol.** Subscription link and QR code, app sign-in (subscription link
  + username), V2Ray links, WireGuard `.conf` files (and QR codes), OpenVPN `.ovpn`
  profiles and L2TP/IPsec server, username, password and key.
- **Animated emoji and coloured buttons** across the whole bot from one imported emoji pack.
- **Rewritten customer texts** in Persian, short and consistent, still editable from the bot.
- **The other panel types stay.** Marzban, PasarGuard, Marzneshin, 3x-ui, Hiddify,
  Rebecca, Nexora, WGDashboard, WG-Mate, MikroTik, IBSng, Mirza Agent and manual sale keep
  working, so services on older panels are served while they move to Manifold.
- Everything else of the base bot: payment gateways, wallet, discounts and gift codes,
  referrals, agents with their own bots, the web admin panel, the Mini App, backups and
  reminders.

## Install

On a fresh Ubuntu 22.04/24.04 or Debian 12/13 server with a domain pointed at it:

```bash
bash <(curl -fsSL https://raw.githubusercontent.com/FarzadSec/Manifold-Bot/main/install.sh)
```

The script asks for the bot token, the admin's Telegram id, the domain and database
names, then installs Apache, PHP, MySQL, a Let's Encrypt certificate, the bot and its
cron jobs, and sets the webhook. Afterwards `manifold-bot` opens its menu.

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
locations it found. Optional: define **App → Locations** in Manifold (Germany, Netherlands…)
to sell by location; each location gathers inbounds of any server and protocol.

## Sale profiles

Open a Manifold panel in **Admin → Manage panel** and press **🧩 Sale and delivery profile**
for the panel's defaults, or open a product and press **🧩 Manifold settings** for that
product. A product only stores what it changes.

| Setting | Meaning |
|---|---|
| Locations | Manifold app locations whose inbounds are used; "All" = every inbound |
| Protocols | Only inbounds of these protocols |
| Fixed inbounds | Exactly these inbounds, ignoring locations and protocols |
| Accounts per purchase | 1–20; a plan for two people is 2 |
| Volume | Each account gets the plan's whole volume, or the volume is shared out |
| Simultaneous IPs | V2Ray inbounds, per account (`limitIp`) |
| OpenVPN/L2TP sessions | Per account (`userLimit`) |
| Devices | Devices that may fetch the subscription or sign in to the app (`limitHwid`) |
| Speed | Mbps in each direction |
| Panel group | Group name the accounts get in Manifold |
| Delivery | Which of the items below the customer receives |

Inbounds are picked at purchase time, so an inbound added to a location later is part of
new purchases without editing products, and a renewal attaches the service to inbounds
its plan gained since it was sold. **👁 Preview a purchase** lists what a purchase would
create right now.

Examples:

- *WireGuard for two:* protocols = WireGuard, accounts = 2, volume = whole for each.
- *Unlimited, every protocol and location, for the app:* locations = All, protocols = All,
  accounts = 1, delivery = everything.
- *50 GB V2Ray for a family of three:* protocols = VLESS/VMess/Trojan, accounts = 3,
  volume = shared, devices = 2.

## What the customer receives

After a purchase (or a test account, a link change, a location change, or "📥 Get configs"):

1. a summary with the subscription QR code (plan, location, volume, duration, and how many
   people the service is for);
2. for each account: the subscription link, the app sign-in (link + username), L2TP/IPsec
   server, username, password and key, and the V2Ray links;
3. WireGuard `.conf` files (and, if chosen, QR codes for the phone app) and OpenVPN `.ovpn`
   profiles, rendered the same way as Manifold's own config pack.

The subscription link is offered only when the plan has V2Ray inbounds, since proxy apps
import nothing else from it.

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
- `$telegram_api_base` in `config.php` points the bot at a self-hosted Bot API server;
  updates relayed by one are checked by the webhook secret instead of Telegram's addresses.

## License

AGPL-3.0, see [LICENSE](LICENSE). Manifold Bot is a fork of
[Mirza Bot](https://github.com/mahdiMGF2/mirzabot); see [NOTICE](NOTICE).
