# 🛒 LatePoint+ Marketplace — Developer Guide

> **For 3rd party developers who want to list their LatePoint+ add-ons in the built-in Marketplace tab.**

---

## How It Works

The LatePoint+ **Addons Manager** includes a **3rd Party** tab that pulls add-on listings from external JSON feeds. When a site owner opens the tab, the plugin fetches each registered feed URL and displays the results as native-styled cards — with a **Buy** button linking to your site, and an **Activated** badge if the customer already has your plugin installed.

To get listed you need to:

1. [Set up a JSON feed endpoint](#1-set-up-your-json-feed) — a URL that returns your addon data.
2. [Test your feed](#2-test-your-feed) — validate the response structure.
3. [Submit a GitHub issue](#3-submit-a-github-issue-to-get-listed) — so we can add your feed URL to the plugin.

---

## 1. Set Up Your JSON Feed

Your feed must be a publicly accessible URL that returns a JSON response in the following format.

### Response Format

```json
{
  "addons": [
    {
      "title":          "My Awesome Addon",
      "description":    "A short one or two sentence description of what your addon does.",
      "image_url":      "https://yourdomain.com/assets/addon-banner.png",
      "developer_name": "Your Name / Company",
      "price":          "$49",
      "buy_url":        "https://yourdomain.com/buy/my-awesome-addon",
      "plugin_slug":    "my-awesome-addon/my-awesome-addon.php",
      "badge":          "NEW"
    }
  ]
}
```

### Field Reference

| Field | Required | Description |
|---|---|---|
| `title` | ✅ Yes | The name of your addon as shown on the card. |
| `description` | Recommended | Short description (1–2 sentences). Shown in the card body. |
| `image_url` | Recommended | URL to a banner image (any aspect ratio, displayed at ~130px height). Use a transparent PNG or a clean product screenshot. |
| `developer_name` | Recommended | Your name or company. Shown below the title in smaller text. |
| `price` | Recommended | Display price, e.g. `"$49"` or `"From $29/mo"`. Shown on the Buy button. |
| `buy_url` | ✅ Yes | The URL the Buy button links to. Opens in a new tab. |
| `plugin_slug` | Recommended | The WordPress plugin file slug, e.g. `"my-addon/my-addon.php"`. If the customer already has this plugin active, the Buy button is replaced with an **Activated** badge. |
| `badge` | Optional | A short label shown on the card, e.g. `"NEW"`, `"SALE"`, `"POPULAR"`. |

> **You can list multiple add-ons in a single feed** — just add more objects to the `addons` array.

---

## 2. Test Your Feed

Before submitting, confirm your endpoint returns valid JSON:

```bash
curl -s "https://yourdomain.com/wp-json/lp-addons/v1/list" | python3 -m json.tool
```

Or paste your URL into [jsonlint.com](https://jsonlint.com) or [reqbin.com](https://reqbin.com).

**Checklist before submitting:**

- [ ] URL is publicly accessible (no authentication required)
- [ ] Returns `Content-Type: application/json`
- [ ] Response contains a top-level `addons` array
- [ ] Every entry has at least `title` and `buy_url`
- [ ] `image_url` points to a reachable image (HTTPS)
- [ ] `plugin_slug` matches your WordPress plugin's main file path

### Hosting Options

You don't need a WordPress REST API — any URL returning the correct JSON works:

| Option | Example URL |
|---|---|
| WordPress REST API | `https://yourdomain.com/wp-json/lp-addons/v1/list` |
| GitHub raw file | `https://raw.githubusercontent.com/yourname/repo/main/lp-feed.json` |
| Static file on any host | `https://yourdomain.com/lp-marketplace.json` |
| CDN / Gist | `https://gist.githubusercontent.com/yourname/abc123/raw/lp-feed.json` |

> **💡 Tip:** A GitHub raw file is the simplest option — create a `lp-feed.json` file in your plugin repo and link to the raw URL.

---

## 3. Submit a GitHub Issue to Get Listed

Once your feed is ready, open an issue on our GitHub repository so we can add your URL to the plugin.

### Issue Template

Go to: **[github.com/latepointdev/latepoint-plus/issues/new](https://github.com/latepointdev/latepoint-plus/issues/new)**

Use the title format:

```
[Marketplace Listing] Your Addon Name — Developer Name
```

Include the following in the issue body:

```markdown
## Marketplace Listing Request

**Developer / Company Name:** Acme Dev Ltd
**Website:** https://acmedev.com
**Contact Email:** hello@acmedev.com

## Feed Details

**Feed URL:** https://acmedev.com/wp-json/lp-addons/v1/list
**Number of Addons in Feed:** 2

## Addons Being Listed

| Title | Price | Buy URL |
|---|---|---|
| My Addon Pro | $49 | https://acmedev.com/buy/my-addon-pro |
| My Addon Lite | Free | https://acmedev.com/my-addon-lite |

## Confirmation Checklist

- [ ] My feed URL is publicly accessible
- [ ] My feed returns valid JSON in the LatePoint+ format
- [ ] I have tested the response at the URL above
- [ ] All `buy_url` values point to my own website
- [ ] I agree to keep the feed URL stable (no breaking changes without notice)

## Additional Notes

<!-- Any extra info, screenshots, etc. -->
```

---

## 4. Review Process

Once your issue is submitted:

1. We'll verify your feed URL returns valid data.
2. Your feed URL is added to `third-party-feeds.php` in the plugin — it will appear in all users' Marketplace tabs on next release.

> We aim to review listing requests within 24hrs.

---

## Keeping Your Listing Up to Date

- **Adding or removing addons:** Update your JSON feed directly — no action needed from us.
- **Changing your feed URL:** Open a new GitHub issue referencing your original listing request.
- **Removing your listing entirely:** Open an issue with the title `[Marketplace Removal] Your Developer Name`.

---

## Example Feed File

Here's a ready-to-use template you can save as `lp-feed.json` in your plugin repo:

```json
{
  "addons": [
    {
      "title":          "My Addon Pro",
      "description":    "Extends LatePoint+ with advanced scheduling tools for high-volume businesses.",
      "image_url":      "https://raw.githubusercontent.com/yourname/my-addon/main/assets/banner.png",
      "developer_name": "Acme Dev",
      "price":          "$49",
      "buy_url":        "https://acmedev.com/buy/my-addon-pro",
      "plugin_slug":    "my-addon-pro/my-addon-pro.php",
      "badge":          "NEW"
    }
  ]
}
```

Host this at:
```
https://raw.githubusercontent.com/yourname/my-addon/main/lp-feed.json
```

---

## Questions?

Open a [GitHub Discussion](https://github.com/latepointdev/latepoint-plus/discussions) or email us at **support@latepoint.dev*.

---

*LatePoint+ is an open-source addon for the [LatePoint](https://latepoint.com) appointment booking plugin.*
