# Gobo launch checklist

Two products, two stores:

- **Gobo Tour Dates (Lite)**: free, on WordPress.org. Brings in buyers for Pro.
- **Gobo Tour Dates Pro**: paid add-on on CodeCanyon. A purchase code turns on updates and support. Features never depend on it.

Do the steps in order. The ones marked **(you)** need your accounts or decisions; everything else is ready in the repo.

## 1. Before you submit anything

1. **(you)** Merge PR 5 (Lite), then PR 6 (Pro).
2. **(you)** Create a WordPress.org account. Put that username in `gobo-tour-dates/readme.txt` on the `Contributors:` line (it says `gobo` now).
3. **(you)** Create an Envato author account and fill in your tax and payout details.
4. **(you)** Decide where these live (one domain is fine, for example `gobo.yourdomain.com`):
   - a **demo site** with Lite and Pro installed and the sample tour loaded. CodeCanyon requires a live preview link.
   - the **licence server** (any PHP 7.4+ hosting with HTTPS).
   - a **support** page or email.
5. **(you)** The sample tour's merch photos (`gobo-tour-dates/assets/sample/`) ship inside the free plugin. Confirm you have the right to redistribute them, or swap in your own photos or CC0 ones.
6. **(you)** Test once on a real site: WordPress 7.2, a few popular themes (Astra, Kadence, GeneratePress, Hello Elementor, Twenty Twenty-Five), Elementor and WooCommerce. Install the **Plugin Check** plugin from WordPress.org and run it on both plugins. Tell Claude about anything it flags.
7. Optional: take settings-screen screenshots on that site and add them as `screenshot-6.png` and up in `.wordpress-org/`, with captions in the readme.

## 2. Build the release files

From the repository root:

```
python3 release/build.py --licence-api https://YOUR-LICENCE-SERVER/gobo-licence
```

This checks versions and PHP syntax, then writes to `dist/`:

| File | Use |
|---|---|
| `gobo-tour-dates-0.1.0.zip` | WordPress.org submission (Lite) |
| `gobo-tour-dates-pro-0.1.0.zip` | Pro plugin, also uploaded to the licence server |
| `codecanyon/gobo-tour-dates-pro-0.1.0-codecanyon.zip` | CodeCanyon "Main File": both plugin zips, documentation, licensing, README-FIRST |

## 3. WordPress.org (Lite)

1. Go to https://wordpress.org/plugins/developers/add/, upload `dist/gobo-tour-dates-0.1.0.zip` and accept the guidelines. Check the slug it shows is `gobo-tour-dates`. If it differs, tell Claude before going further, because the text domain must match.
2. Wait for the review email. It usually takes a few weeks. Reply from the same email address. If they ask for changes, forward the email to Claude.
3. Once approved, upload with SVN:
   ```
   svn co https://plugins.svn.wordpress.org/gobo-tour-dates gobo-svn
   cd gobo-svn
   unzip ../dist/gobo-tour-dates-0.1.0.zip && cp -R gobo-tour-dates/* trunk/ && rm -rf gobo-tour-dates
   cp -R ../.wordpress-org/* assets/        # banners, icons, screenshots, blueprints/
   svn add --force trunk assets
   svn cp trunk tags/0.1.0
   svn ci -m "Gobo Tour Dates 0.1.0" --username YOUR-WPORG-USERNAME
   ```
4. Check the listing page: banner, icon, screenshots, and the **Live Preview** button (it uses `assets/blueprints/blueprint.json` and loads the sample tour).

## 4. Licence server (do this before CodeCanyon)

1. Make an Envato personal token at https://build.envato.com/create-token/ with "View your items' sales history".
2. Upload `licence-server/` to your HTTPS hosting and create `config.php` as described in `licence-server/README.md`. Leave `GOBO_ITEM_ID` as `0` until CodeCanyon gives you the item ID.
3. Upload `dist/gobo-tour-dates-pro-0.1.0.zip` to the `GOBO_ZIP` path.

## 5. CodeCanyon (Pro)

On the upload form (WordPress category, for example **WordPress › Calendars**):

| Field | What to use |
|---|---|
| Name | Gobo Tour Dates Pro: Tour Map, Fan Club and Alerts for Bands |
| Description | Paste `release/listing/codecanyon-description.html`. Swap in your demo link and images. |
| Thumbnail (80×80) | `release/listing/codecanyon/thumbnail-80x80.png` |
| Inline preview (590×300) | `release/listing/codecanyon/inline-preview-590x300.jpg` |
| Main file | `dist/codecanyon/gobo-tour-dates-pro-0.1.0-codecanyon.zip` |
| Live preview URL | your demo site |
| Compatible with | WordPress 6.5 to 7.2, Elementor, WooCommerce, Gutenberg |
| Files included | PHP, JavaScript, CSS, HTML (documentation) |
| Tags | tour dates, events, concerts, bands, gigs, music, fan club, map, tickets, merch |
| Price | Suggested $39 to $49 for a Regular licence (similar event and tour plugins sell for about that). |

**Message to the reviewer:**

> The free base plugin, Gobo Tour Dates, is on WordPress.org (link) and included in the download. Pro is an add-on that requires it. The purchase code only enables automatic updates and support; every feature works without it, per Envato's guidance. All fan data stays in the buyer's WordPress database.

Review usually takes a few days to two weeks. If it's rejected with notes ("soft reject"), forward them to Claude.

## 6. After CodeCanyon approves

1. Put the item ID in the licence server's `config.php` (`GOBO_ITEM_ID`).
2. Point the free plugin's **Get Gobo Pro** button at your item page. Build with `--pro-url https://codecanyon.net/item/...`, bump Lite to 0.1.1 and commit it to SVN (see 7).
3. Test a real purchase code on your demo site: Gobo › Pro licence › Activate.

## 7. Every update after launch

1. Bump the version in the plugin header, the version constant (`GOBOTD_VERSION` / `GOBOTDP_VERSION`) and `Stable tag` in readme.txt, and add a changelog line. The build stops if these don't match.
2. Run `python3 release/build.py --licence-api ... --pro-url ...`.
3. Lite: copy into SVN `trunk/`, `svn cp trunk tags/X.Y.Z`, commit.
4. Pro: upload the new Main File on CodeCanyon (Edit item › Update). Then put the new Pro zip on the licence server and change `GOBO_VERSION`. Buyers see the update within 12 hours.
