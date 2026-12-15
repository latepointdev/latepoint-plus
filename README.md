# LatePoint+

> A unified addon for [LatePoint](https://latepoint.com) that consolidates multiple productivity and power-user features into a single, lightweight plugin. Manage everything from a native **Addons Manager** — activate only what you need.

---

## 📦 Modules in v1.1.4

### ✅ Live Modules

#### 📚 Courses
Create multi-session courses with fixed session dates. Customers enrol once and are booked into all sessions automatically.
- Capacity and "already enrolled" checks are made under a database lock, so the last place cannot be sold twice
- Define sessions with dates, times, and durations
- Native detail view and checkout modal using LatePoint's lightbox system
- Pay Later, or card payment through Airwallex (the payment is verified with Airwallex before anyone is enrolled)
- Customer cabinet "My Courses" tab with session schedule, location, and downloadable materials
- Enrolment checkout with coupon & gift card support
- Automatic booking creation per session
- **Requires:** LatePoint Pro Features

#### 🔀 Bulk Services
Add multiple services to an order at once from a categorised list — no need to open individual forms.
- Quick bulk selection with category filtering
- Works directly within the order edit screen
- AJAX-powered — no page reload

#### ⚡ Quick Status
Toggle services active/disabled directly from the services list with a single click.
- Instant AJAX updates
- Visual feedback on current status
- Permission-aware (respects user roles)

#### 🚀 Quick Button
Adds contextual "New Item" buttons to LatePoint admin page headers for faster navigation.
- Appears automatically on relevant pages
- Covers Services, Agents, Customers, Locations, Categories, Extras, Processes
- Pro support for Bundles and Custom Fields

#### ⚡ Dynamic Pricing
Create conditional pricing rules that automatically adjust booking prices based on any number of factors.
- Fixed amount or percentage-based modifiers (increase or decrease)
- Conditions: service, service category, agent, location, date (including day of week and date ranges), time of day, number of attendees
- AND/OR logic for combining conditions (checked top to bottom)
- Rules can apply to the full amount, the deposit, or both; optionally per attendee
- A percentage is always a percentage of the service price, and the breakdown line equals what is charged
- Price breakdown shown on customer-facing booking summary
- **Requires:** LatePoint Pro Features

#### 🎁 Gift Cards
Gift cards customers can spend across several bookings, and sell online. This module includes everything from the separate *LatePoint Gift Cards* plugin, so that plugin is no longer needed.
- A gift card is a **payment**, not a discount: the order total is unchanged, the amount sent to the payment processor is reduced (the checkout skips the payment step when the card covers everything), and the card shows as its own payment in LatePoint's transaction lists and invoices
- Cards can be typed into the gift card box or the coupon box at checkout; partial use is supported and the balance carries over
- Generate single or bulk cards (12 random characters, unguessable; wrong guesses are rate-limited); set an expiry date, optionally restrict a card to one customer
- **Sell gift cards online:** create offers (price, value, validity), share each offer's buy link or place the `[latepoint_gift_cards]` shortcode on any page. The buyer pays through a LatePoint invoice, the card is created once payment is confirmed (never twice, even if the payment notification repeats), and the buyer and an optional recipient are emailed with a link to a digital card they can view or print
- Full ledger of every deduction, refund and adjustment; credit returns to the card when an order is cancelled or deleted; cancelling a gift card sale switches the card off
- Courses can be paid with a gift card too
- Deactivate the separate *LatePoint Gift Cards* plugin when you switch: it uses the same database tables, so your cards, offers and sales carry over untouched. While it stays active, this module stays off.

---

### 🧪 Beta Modules

> Beta modules must be enabled via the **Enable Beta Modules** toggle in the Addons Manager. They are stable but still receiving feedback.

#### 💳 Airwallex Payments *(Beta)*
Accept global payments through Airwallex with competitive processing rates.
- Drop-in card payment form integrated into the LatePoint checkout
- Secure payment intent flow
- Test & live mode support

---

### 🔧 Always On

#### 🖥️ UI Updates
Applies visual enhancements and V5 design-system improvements to the LatePoint admin interface. Always active, cannot be disabled.

---

## 🛒 3rd Party Marketplace

The **Addons Manager** includes a **3rd Party** tab that surfaces add-ons built by independent developers, displayed natively alongside official modules.

- Developers publish a simple JSON feed — cards are fetched and displayed automatically
- **Buy** button links to the developer's site in a new tab
- If a 3rd party plugin is already installed on the site, it shows as **Activated**

**Are you a developer?** See [`MARKETPLACE.md`](MARKETPLACE.md) for the full guide on how to create a feed and get your add-on listed.

---

## Requirements

| Requirement | Version |
|---|---|
| WordPress | 5.0 or higher |
| PHP | 7.4 or higher |
| LatePoint | Latest version |
| LatePoint Pro Features | Required for Courses and Dynamic Pricing |

---

## Installation

1. Download the latest release from the [Releases](https://github.com/latepointdev/latepoint-plus/releases) page
2. Upload the `latepoint-plus` folder to `/wp-content/plugins/`
3. Activate the plugin through the **Plugins** menu in WordPress
4. Ensure LatePoint is installed and activated
5. Go to **LatePoint → Addons+** to activate individual modules

---

## File Structure

```
latepoint-plus/
├── assets/                     # Per-module CSS & JS
│   ├── airwallex/
│   ├── courses/
│   ├── dynamic-pricing/
│   ├── gift-cards/
│   └── ...
├── lib/
│   ├── class-latepoint-plus.php        # Main plugin class
│   └── modules/                         # One folder per module
│       ├── addons-manager/
│       │   ├── third-party-feeds.php    # 3rd party marketplace feed list
│       │   └── views/index.php
│       ├── airwallex/
│       ├── bulk-services/
│       ├── courses/
│       ├── dynamic-pricing/
│       ├── gift-cards/
│       ├── quick-button/
│       ├── quick-status/
│       └── uiupdates/
├── uninstall.php               # Removes settings on delete (keeps gift card data)
├── MARKETPLACE.md              # Guide for 3rd party developers
├── README.md
└── latepoint-plus.php          # Plugin entry point
```

---

## Changelog

### 1.1.4
- **New (Gift Cards):** the separate *LatePoint Gift Cards* plugin (1.1.0) is now part of the module: gift card as a payment at checkout (partial use, skipped payment step, invoice adjustment), gift card offers, shop shortcode, public buy pages, paid-invoice issuance with buyer/recipient emails, digital card page, refunds on cancelled or deleted orders, coupon-box support, and the admin Gift Cards / Gift Card Shop screens. Existing cards, offers and sales are kept: the tables are shared and are upgraded in place.
- **Hardened while porting:** refunds and top-ups are atomic SQL increments; the admin balance edit refuses to overwrite a balance that changed while the form was open; cards with history are switched off instead of deleted; expiry is judged on the site's date (a card works through its last day); negative amounts are clamped; codes are 12 random characters; an hourly job completes sales whose payment notification was missed and repairs interrupted issuing without ever creating a second card.
- **Changed (Gift Cards):** credit is no longer "reserved" while the customer pays. It is taken when the order is created, as in the separate plugin; the free-checkout path re-checks the balance first.
- **Changed:** when the separate gift cards plugin is active the module stays off instead of clashing with it.

### 1.1.3
- **Removed:** REST API, Marketing Emails, Waiting List (LatePoint now covers it), and the unreleased Language Manager, Merged Emails and Instagram Book Now modules. Their database tables, if any, are left in place.
- **Updated:** Dynamic Pricing is out of beta. Service-level rules now apply to the full amount; percentages are of the service price; the price breakdown shows exactly what is charged and hides deposit-only rules; time-of-day and date conditions fixed (midnight, open-ended ranges); rules are validated on save and the settings screens are admin-only; the condition editor now updates when the target or comparison changes; per-attendee multiplier added to the editor.
- **Security (Gift Cards):** balance can no longer be overspent by concurrent checkouts (single atomic update plus ledger row); credit is reserved while paying and returned if the order fails; refunds are idempotent and issued automatically when an order is cancelled or refunded; admin edits cannot overwrite balances; 12-character unguessable codes with neutral error messages and attempt throttling; Delete button fixed.
- **Security (Airwallex):** the payment is verified with Airwallex (status, order, currency and amount) before an order is confirmed; currency comes only from settings; intent creation is rate-limited.
- **Fixed (Courses):** coupon dates enforced at confirm; gift card credit goes through the shared atomic path; credit restored if no bookings could be created; enrolment is serialised per course; unsupported payment methods are refused instead of silently left unpaid.
- **Fixed (Updater):** only reacts to its own plugin's installs, caches the GitHub response, installs only `latepoint-plus.zip` from GitHub and verifies its SHA-256 when GitHub publishes one; keeps working when LatePoint is deactivated.
- **Fixed (Bulk Services, Quick Status, Quick Button, Addons Manager):** handlers no longer stack when the order form reloads; the Add button recovers from errors; Quick Status asks for a target state (idempotent) and uses LatePoint's roles; button labels are escaped; 3rd-party feeds are fetched over HTTPS with certificate checks, cached and sanitised.
- **Added:** `uninstall.php`; conflict notice is admin-only and network-aware.

### 1.1.2
- **Updated:** Promoted Courses module to stable (full frontend customer cabinet tab, redesigned native details & checkout modals, Pay Later and payment processor integration)
- **Updated:** Airwallex Payments module tagged as Beta
- **New:** Waiting List module (Beta) — frontend join form and admin management
- **New:** REST API module (Beta) — API key management and secure endpoints
- **New:** Gift Cards module — reusable credit codes for customers
- **New:** 3rd Party Marketplace tab in Addons Manager
- **New:** `MARKETPLACE.md` developer guide for external addon listings
- **Improved:** Addons Manager now has a tabbed layout (Addons / 3rd Party)
- **Improved:** Merged Emails integration for Course enrollments (one email per order)
- **Improved:** Email smart variables (`{{customer_first_name}}` etc.) now populate correctly in Course notifications
- **Fixed:** Course modal close (X) icon duplication & backdrop dismiss behaviour
- **Fixed:** Waiting List `submit_request` network error for guest users
- **Fixed:** Dynamic Pricing compatibility with LatePoint 5.2.4 cart system

### 1.1.0
- **New:** Automatic Recurring Appointments — service-level recurring booking configuration

### 1.0.0
- Initial release: Bulk Services, Quick Status, Quick Button

---

## Support & Contributing

- **Bug reports / feature requests:** [Open an issue](https://github.com/latepointdev/latepoint-plus/issues)
- **3rd party marketplace listing:** See [MARKETPLACE.md](MARKETPLACE.md)
- **General questions:** [Latepoint Dev](https://latepoint.dev)

---

## License

GPL v2 or later — see [LICENSE](LICENSE) for details.

---

*Developed by [Latepoint Dev](https://latepoint.dev)*
