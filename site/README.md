# Laminate website

The marketing site for Laminate Tour Dates, built as a WordPress theme (`laminate-site/`) that runs the Laminate plugins themselves, so the site doubles as the live demo.

## What's in it

| Page | What it does |
| --- | --- |
| Home | Landing page with the real plugin embedded, features, presets, Lite vs Pro table |
| Live demo (`/demo/`) | The full Pro tour list and map, plus past shows, merch, fan club, city votes, songbook, squads, giveaways, social wall and alerts. A **Customize** panel restyles the plugin live in the visitor's browser (presets, every colour, date formats, fonts, buttons, map). Nothing is saved on the site. |
| Pricing | Lite (free, links to WordPress.org) and three one-time Pro licences sold with the **Freemius overlay checkout** |
| Docs | 14 guides with a sidebar and next/previous links (child pages of Docs) |
| Support, Changelog, Privacy, Licence terms, Thanks | Plain pages. Privacy and Licence terms are drafts to check before launch. |

All page words live in `laminate-site/content/*.html`. Each file starts with a comment holding its title, parent, order and so on.

The home page's preset cards (`assets/home-look.js`) restyle the whole home page, including the real tour list, in the visitor's browser. The look lasts until the tab closes, and the demo opens in it too. Stadium Pop puts the page back to its own colours.

## Set it up (no terminal needed)

1. On a fresh WordPress site, install **Laminate Tour Dates** (Lite) and **Laminate Tour Dates Pro** from their zips (Plugins > Add New > Upload Plugin) and activate both.
2. Upload `laminate-site.zip` under Appearance > Themes > Add New > Upload Theme, and activate it.
3. Go to **Appearance > Laminate site setup** and press **Set up the site**. It builds every page, the menus and the demo band's tour (about a minute, while shows are placed on the map).
4. In **Appearance > Customize > Laminate site**, add the support email and the Freemius **plan ID**. The product ID (48523) and public key are already filled in. Check the prices and licence names.

Press **Update the site** after installing a newer theme to refresh the page words. **Reset the demo tour** reloads the demo shows, clearing visitors' RSVPs and votes.

## Set it up with WP-CLI

```
LAMINATE_LITE_ZIP=laminate-tour-dates.zip LAMINATE_PRO_ZIP=laminate-tour-dates-pro.zip ./site/setup.sh /path/to/wordpress
```

`wp laminate-site setup` and `wp laminate-site reset` do the same as the two buttons. A nightly `./site/setup.sh /path/to/wordpress --reset` from cron keeps the demo fresh.

## Notes

- The Freemius checkout opens as an overlay on the pricing page, sells lifetime licences (1 site, 5 sites, unlimited) and sends buyers to `/thanks/`. Freemius handles payment, sales tax, licence keys and updates, so no separate licence server is needed.
- The Buy buttons say "Coming soon" until the plan ID is set. Admins see a note saying so.
- Inter and Inter Tight are bundled (SIL Open Font License), so the site makes no Google Fonts calls except when a demo visitor picks a font in the style panel.
- The demo's style panel reads every preset straight from the installed plugin, so it always matches what artists get.
- The plugin's own Customize button (Lite 0.1.18) is switched off on this site, because it would sit on top of the demo's button and save for every visitor. It works on one private page, `/try-customize/`, which logged-in admins reach from **Try Customize** in the toolbar. That page saves to its own copy of the settings (`lamsite_try_customize`), never to the live demo. The page is made the first time an admin opens the dashboard. See `inc/try-customize.php`.
- The panel can be dragged by its header on tablets and computers. On phones it is a sheet that drags taller or shorter. Changing a setting brings what it affects into view and marks it. `affected()` in `assets/panel.js` works that out by trying the setting at another value for an instant and comparing how everything on the page is drawn, so new settings and new blocks need no list. Settings that touch most of the page run the marker around the screen instead.
- Date formats are written in the browser by `assets/dates.js`, a copy of the plugin's `LAMTD_Dates` class. When that class changes, change this file too.

### Demo content

Setup also fills the Pro demo pages so none open empty: four giveaways (with entry counts), a busy social wall for the next three shows (40 posts each: photos, carousels and short muted reels, with likes and comments), city votes, a sample squad with a chat (linked from the Squads page), "Listen on" buttons in the Songbook (they open each service's home page, because the band is made up) and ten photos on each past show. The photos and clips in `laminate-site/assets/demo/` are Adobe Stock free-tier assets; the fan names and handles are made up. "Reset the demo tour" removes all of it and loads it fresh.

### Launch tools (Customize > Laminate site)

- **Promo video:** paste a YouTube or Vimeo link (best, since it streams and saves hosting) or pick an MP4 from the Media Library, plus an optional phone MP4. A lighter copy in the same shape goes to phones, tablets and data-saver connections. A taller cut (3:4, 4:5 or 9:16) plays on phones (640px wide or less) in its own shape, with its own cover image (Promo video: cover image for phones), and the cover is sized before anything loads, so the page doesn't jump. Leave it empty and phones get the 16:9 film. The home page then shows a cover with a play button under the hero, and the video plays right there in the cover, so visitors can keep scrolling (it pauses when scrolled out of view). Nothing loads from YouTube or Vimeo until someone presses play. You can set the cover image, heading and length shown. Leave both empty to hide it.
- **Coming soon page** (on by default): visitors who aren't logged in see a teaser, sent with `noindex`. You see the real site while logged in. The preview link on Appearance > Laminate site setup lets friends see it too. Untick it to launch.
- **Search:** titles, meta descriptions, Open Graph and Twitter cards (default share image `assets/og-card.png`, 1200x630), and SoftwareApplication structured data with the prices. The WordPress sitemap is at `/wp-sitemap.xml`, with users, Thanks, Privacy and Terms left out. These tags switch off automatically if Yoast, Rank Math, SEOPress or AIOSEO is installed.
- **Analytics:** paste the Cloudflare Web Analytics token. It sets no cookies, so you don't need a consent banner, and logged-in editors aren't counted.
