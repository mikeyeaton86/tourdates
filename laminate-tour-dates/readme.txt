=== Laminate Tour Dates ===
Contributors: goboapp
Tags: tour dates, gigs, events, concerts, bands
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.27
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Beautiful tour dates for bands, comedians and theatre companies: named tours, festivals, ticket badges, filters, show pages and past shows.

== Description ==

Laminate lists your tour beautifully, for free.

* Add shows by writing them like you'd text them, or paste your whole tour. Laminate picks out the dates, venues, cities, times and tickets, and you tap anything to correct it. It's read in your own browser and isn't sent anywhere else.
* A full-screen place for your shows that works as well on an iPad or a phone as on a laptop: list and calendar, one-tap ticket status, copy, postpone and Undo.
* Unlimited shows, named tours and festival appearances, with your play day highlighted.
* One chronological list with tour tags, plus buttons to show a single tour or just festivals.
* Notices on your dates: Just added, Extra show added, Matinee added, Final tickets released, Postponed, Rescheduled (with the old date crossed out), New venue, Moved to a bigger venue, Cancelled, Final show of the tour, Hometown show, Special guest announced, Free entry, or your own words.
* Ticket badges: On sale, Pre-sale, Coming soon, a "% left" bar for nearly sold out shows (or your own words, such as "Almost gone", filled as far as you like), and a bold Sold out stamp (or a quiet badge).
* A shop-style location dropdown and a filters panel: month, tickets, show type, venue size, accessibility, age and price.
* A page for every show with times, an on-sale countdown, "I'm going", add to calendar and share.
* "I'm going" on every date in the list, with a prompt inviting fans to tap it. Afterwards fans are offered their share card to post or send.
* Running orders on upcoming and past show pages: support acts with labels and links, stage times, doors and curfew. You choose when fans see the acts and when they see the times.
* Secret shows that appear when fans enter your passcode.
* Past shows with set lists, encores, a playlist link and a photo gallery.
* Share cards fans can post to their stories.
* Merch cards that link to your shop, with sale prices shown as % off or amount saved.
* Five style presets (Stadium Pop, Neon Arena, Velvet Playbill, Gig Poster, Daybreak) as a starting point. Every colour, font and button style can be changed, including badge colours, the festival colour, button gradients, font sizes and your own uploaded fonts, with a live preview.
* Google event listings (schema.org data) so your shows can appear in search.
* Show or hide anything: every section, button, label and breadcrumb has its own on/off switch.
* A Customize button on your own page: restyle your dates where they are, see every change straight away, then press Save. Only you see it.
* Smooth, accessible motion that respects "reduce motion", and a layout built for phones first.
* Works with any theme. Blocks, Elementor widgets, and the shortcodes `[laminate_tour_dates]` and `[laminate_merch]`.
* Translation-ready.

= Laminate Pro =

Laminate Pro is a separate add-on, sold on the Laminate website. It adds an animated 3D tour map with Play the tour, fan alerts and your own email list, fan profiles and a fan club, super-fan tiers and perks, waitlists, presale codes, VIP packages, city votes, set list voting, the Songbook, giveaways, squads, fan photos and memories, a social wall, Shopify and WooCommerce merch sync, imports from CSV, Bandsintown and Songkick, fan insights and A/B tests. Everything in this free plugin stays free and fully working without it.

== Installation ==

1. Install and activate Laminate Tour Dates.
2. Open Laminate in the WordPress menu and press Add shows.
3. Write your shows like you'd text them, one on each line, or press "Use a form". Publish when they look right.
4. Add the "Laminate tour dates" block to a page, or use `[laminate_tour_dates]`.
5. Pick a style in Laminate → Look, and tap anything on the page to change it.

Want to see it first? Open Laminate and choose "Or try it with a sample tour". It adds dates, a festival and merch for a made-up band. "Remove the sample tour" in Laminate → Settings deletes only that sample content.

== Frequently Asked Questions ==

= Which fonts can I use? =

Any of the 1,900+ Google fonts, picked from a searchable list, plus your theme's fonts or your own uploaded font files.

= Can I try it before adding my own dates? =

Yes. Use the Live Preview button on this page to try it in your browser, or open Laminate on your own site and choose "Or try it with a sample tour".

= How do I show past shows? =

Use the block and choose "Past shows", or `[laminate_tour_dates when="past"]`.

= Can I save more than one style, or compare two? =

Yes. In Laminate > Look, save your look under a name (Style A, Style B and so on). Switch your whole site to any saved style, or give one list its own style with the block's or Elementor widget's Style setting, or `[laminate_tour_dates style="Style B"]`.

= Can I change how dates are written? =

Yes. Laminate > Look > Details > Dates has 12 ready-made formats, such as September 29, 2026, 29.09.26, 09.29.26 and 29 Sept 26, or type your own. You also choose the separator, the weekday, the year, capitals or lower case, and whether the tour list stacks the date, writes it above the venue or gives it its own column.

= Can the dates fade as fans scroll? =

Yes. Dates fade back as they leave the top of the screen and rise in at the bottom. It is on for phones and tablets by default; change it in Laminate > Look > Details > Movement. Visitors who ask their device to reduce motion never see it.

= Can I restyle my dates without going into the admin? =

Yes. Log in, open any page with your dates and press Customize. Pick a preset or change colours, dates, fonts, buttons and badges, and the page changes as you go. Fans see nothing until you press Save, and Earlier looks brings back how your dates looked before. Fans never see the button. Only people who can change Laminate's settings do, and you can switch it off in Laminate → Settings.

= Can I show one tour only? =

Yes: `[laminate_tour_dates tour="skyline-world-tour"]`, using the tour's slug. Use `tour="festivals"` for festival appearances.

= Does Laminate add a credit link to my site? =

Only if you switch on the "Made with Laminate" badge in Laminate → Settings. It is off by default.

= Does Laminate contact other services? =

Not by default. Google fonts are off until you choose where they load from in Laminate → Settings. If you choose "From your own site", your server fetches the font files from Google when you save, and visitors never contact Google. If you choose "From Google", visitors' browsers load them from fonts.googleapis.com ([Google privacy policy](https://policies.google.com/privacy)). Once either is on, the font picker in the admin also previews font names from Google. The "Google Calendar" button only opens Google Calendar when a fan clicks it.

= What does Laminate store about fans? =

"I'm going" stores a count on each show and a cookie in the fan's browser so they aren't counted twice. Unlocking secret shows stores a cookie. No personal data is stored.

== External services ==

Laminate works without any outside service. It only connects to these when you choose to use them:

* **Google Fonts** (fonts.googleapis.com and fonts.gstatic.com), only after you switch Google fonts on in Laminate → Settings (off by default). With "From your own site", the files are downloaded to your own site when you save your settings, and visitors never contact Google. If you choose "From Google", visitors' browsers load the fonts from Google, which receives their IP address and browser details. [Terms](https://developers.google.com/fonts/terms), [privacy policy](https://policies.google.com/privacy).
* **Google Calendar** (calendar.google.com), only when a fan clicks a "Google Calendar" button. The show's name, date, time and venue are sent in the link so Google Calendar can fill in the event. [Terms](https://policies.google.com/terms), [privacy policy](https://policies.google.com/privacy).
* **Google Maps** (www.google.com/maps), only when a fan clicks "Directions" on a show page. The venue and city are sent in the link. [Terms](https://policies.google.com/terms), [privacy policy](https://policies.google.com/privacy).
* **YouTube** (www.youtube-nocookie.com) or **Vimeo** (player.vimeo.com), only if you add a video from there to your show pages, and only when a fan presses play. The player then loads from that service, which receives the fan's IP address. YouTube: [terms](https://www.youtube.com/t/terms), [privacy policy](https://policies.google.com/privacy). Vimeo: [terms](https://vimeo.com/terms), [privacy policy](https://vimeo.com/privacy).

Links you add yourself (tickets, playlists, merch shops, Instagram handles) open those sites only when a fan clicks them.

== Screenshots ==

1. The tour list in the Stadium Pop style, with tour buttons, location and filters.
2. On a phone: badges and tickets side by side, I'm going and Add to calendar.
3. A show page with countdown, details and share.
4. Past shows with set list, notes and a photo gallery with photographer credits.
5. Merch cards with sale prices and a Buy button on the photo.
6. Add shows by writing them like you'd text them.
7. Look: your real page, with every style, colour and font beside it.
8. The Shows screen, with your next show at the top.

== Upgrade Notice ==

= 0.1.6 =
Past shows get a Showcase: the band's photos as a big cinematic slideshow.

= 0.1.5 =
Tidier festival dates and a clearer Tickets button for several outlets.

= 0.1.4 =
Sell through more than one ticket company: the Tickets button opens into a menu of outlets.

= 0.1.3 =
Laminate blocks now look like your site inside the block editor.

= 0.1.2 =
Cleaner list rows on phones: nothing overlaps the I'm going pills any more.

= 0.1.1 =
Tidier list rows on phones and smoother buttons as rows appear.

= 0.1.0 =
First version.

== Changelog ==

= 0.1.27 =
* Show pages: the price, the status and the buttons now sit on one line at the same height, in line with the photo above and the sections below. Checked in every layout and for every ticket status.
* Phones: the status and the Tickets button are the same width in every row of the tour list.

= 0.1.26 =
* Upcoming show pages have a new, calmer design: a big photo, one Buy tickets button, the price and status beside it, and calendar, share and directions as quiet links.
* Two layouts to pick from in Look > Layout: Photo, or Ticket, where the tickets stay beside the page as fans scroll. Past shows look the same as before.
* New: photos and a video for shows that haven't happened yet. Add them once in Settings, or for one show. With none added, the page uses photos from your last shows. YouTube and Vimeo load only when a fan taps play.
* New: Getting there, with the venue and a link for directions.
* The two calendar buttons are now one menu.
* Every new part can be moved, renamed, recoloured or switched off.

= 0.1.25 =
* The Add to calendar menu is no longer cut off by the show below it on iPads and other touch screens. It opens upwards when there's no room underneath.

= 0.1.24 =
* Long venue names no longer break in the middle of a word in What fans see, on tablets and phones.

= 0.1.23 =
* Every box has its name above it, and keeps it once you fill the box in: the running order, ticket sellers, tours, merch, Look and Settings.
* New: Add another seller, right where you add a ticket link on Add shows.
* Canada is written out on your page and in lists. "Toronto, CA" read like California.

= 0.1.22 =
* The show form has the seller and note for your main ticket link again, for shows with more than one seller.
* The show form has the region again. It follows the country unless you pick one yourself.

= 0.1.21 =
* Every Laminate screen now has the new design, with one menu: Shows, Merch, Look and Settings.
* New: Look puts your real tour page, show pages and past shows on the screen while you change them. Tap anything on the page to change that part.
* New: Layout. Drag sections into any order, rename them or hide them, on the tour page, on show pages and after a show. The tour buttons and filters can be moved, renamed and hidden too.
* New: Merch in one place. Add a product, change its price or link, reorder and hide it without leaving the screen.
* New Settings, in plain words, that save as you make a change. Laminate can make your merch page for you.
* New: a short set-up the first time you open Laminate.
* After a show: crop a photo and credit its photographer right where you add it.
* Your own text for a show has its own screen instead of the WordPress editor.
* Fixed: merch pictures with their background removed keep working after a site moves to a new address.
* Your shows, tours, colours and settings carry over as they are.

= 0.1.20 =
* New: a full-screen Shows screen, made for iPads, laptops and phones. Your next show is at the top, with every date, past show and draft below it, as a list or a calendar.
* New: write your shows like you'd text them. Type "14 March Rogers Arena Vancouver 7.30pm" or paste a whole tour, check what Laminate understood, tap anything to correct it, and publish. The text is read in your browser and isn't sent to any other service.
* Changes work the same way: "Paris is sold out" or "Dublin moved to 3 March".
* A new show form in short steps, with a live view of what fans see.
* Change ticket status from the list, change many shows at once, copy a show to other dates, and postpone or cancel in two taps, with Undo.
* Your shows, tours and settings stay as they are, and the WordPress list and editor are still there under Help.
* New age limit: 21+.

= 0.1.19 =
* Fixed: the colours in Laminate → Settings show their names again.
* Every colour button now shows the colour in use. Ones you haven't changed say From preset, and Use preset takes one back.
* The pinned live preview takes up less of the screen on tablets, and the settings fit the screen on phones.

= 0.1.18 =
* New: a Customize button on your own pages. When you are logged in and looking at your tour dates, show pages or merch, press it to restyle them in place: presets, colours, dates, fonts, buttons and badges. Nothing changes for fans until you press Save, and fans never see the button or load its files.
* A rainbow outline shows exactly what each change affects.
* Undo a save, or go back to how your dates looked before under Earlier looks. You are asked before losing changes you haven't saved.
* When a list uses one of your saved styles, choose whether you are changing that style or your main look.
* Don't want the button? Switch it off in Laminate → Settings, under Look.

= 0.1.17 =
* Button text is easier to read in the Daybreak, Gig Poster and Riso Pink presets. If you chose your own button colours, they stay as they are.

= 0.1.16 =
* Past show photos now fill the full width of the Showcase slideshow, upright photos included. Prefer the whole photo over a soft blur? Pick it in Settings > Style > Showcase: upright photos.
* Better cropping: photos keep the area where faces usually are. Press Crop on any photo in the show's Photos box to choose the part that always stays in view, with previews for computers and phones.
* The Photos box and the photo picker show the best size to upload: 2400 × 1350 pixels, landscape.

= 0.1.15 =
* New Notice box on every show: Just added, Extra show added, Extra show added due to phenomenal demand, Matinee added, Final tickets released, Postponed, Rescheduled, New venue, Moved to a bigger venue, Final show of the tour, Hometown show, Special guest announced, Free entry, or your own words. It sits above the venue in the tour list and at the top of the show page.
* Rescheduled and moved shows can show the old date and venue crossed out. Add an extra line, such as "Original tickets are still valid", and a last day to show the notice.
* Cancelled shows get the same treatment, with a Details button and diagonal lines across the row. The lines have their own colour, strength and on/off switch. Postponed shows hide their ticket link and calendar buttons until you set a new date.
* New dates drop into the tour list: the other dates part, the new show lands with a glow and its notice writes itself on. Choose the first time each fan sees it, every visit, or off, and pick the glow colour. It works with the Just added, Extra show added and Matinee added notices.
* The "Nearly sold out" badge can say anything you like, such as "Few tickets remain", with a slider for how full it looks.
* In the tour list, the ticket badge ("On sale", "Sold out", your own words) now opens the show page.
* Settings > Notices: three styles, text size and your usual wording. Colours are under Colours > Notices, and each part has its own on/off switch.
* Venue names in the tour list wrap between whole words, with no hyphens. A name only gets smaller when one word is too long for the line.
* Postponed, rescheduled and free shows are marked that way in the Google event data.

= 0.1.14 =
* New Running order box on every show: support acts, stage times, doors and curfew, with a label and a link for each act. It appears on upcoming and past show pages.
* Choose when fans see it: as soon as you add it, a week or a day before, on the day, only after the show, or never. Stage times have their own choice, so you can announce the line-up and hold the times back. Set your usual choice in Settings > Show pages and change it on any show.
* Move or switch off the section, its heading, dots, labels and doors and curfew lines, and give it its own colours.
* Support acts are included in the Google event data once fans can see them.
* Fix: the sample tour's past show was given a date in the future.

= 0.1.13 =
* New Settings > Dates: 12 date formats or your own, used in the tour list, on show pages and on share cards. Choose dots, slashes, dashes or spaces, the weekday, the year, and capitals or lower case.
* Date layouts for the tour list: stacked (month or day first), written out above the venue, or in its own column, with a size slider and their own colour. Festival runs are written as one range, such as 27–29 August 2027.
* Date choices are part of saved styles, and the settings preview shows them as you pick.
* Fix: show, doors and on-sale times (and, far east of London, some dates) were shifted on sites whose time zone isn't UTC.

= 0.1.12 =
* Past shows without a set list say "See the show" instead of "Set list".
* Fix: turning on the badge from the admin notice, or applying a saved style, no longer switches off every show page section.

= 0.1.11 =
* Saved styles and ticket outlets have no maximum.
* Tour list and merch output from shortcodes and blocks is run through wp_kses after add-on filters.

= 0.1.10 =
* Plugin link points to laminatetourdates.com.

= 0.1.8 =
* New Laminate icon.

= 0.1.7 =
* Share cards: the Laminate mark is now off by default, with a switch in Settings > Branding.
* Google fonts are off until you choose how to load them in Settings, and the font picker only previews from Google once they're on.
* Saved-style and settings-preview CSS now loads through WordPress's style queue, with values escaped for CSS.
* HTML from add-ons is sanitized before it's printed. Event data (JSON-LD) for tour lists now prints once in the footer.
* "I'm going" only works on shows the visitor can see, and its cookie is signed.
* Requires WordPress 6.5 or later.

= 0.1.6 =
* Past show photos: new Showcase layout (now the default). One photo fills a wide stage and the next sweeps in while it slowly zooms, with story-style progress bars, the photo number, a pause button, arrows, swipe, arrow keys and a strip of thumbnails. Upright photos sit whole over a soft blur of themselves. Tap a photo for the full-screen viewer.
* Settings > Style: Showcase plays by itself (on, slow or off), how photos change (wipe, slide or dissolve), slow zoom on or off, and how upright photos fit. Settings > Elements: switch off the bars, photo number, arrows, pause button or thumbnails.
* Settings > Show pages: your own heading above the photos (default "From the stage"). Photos now come before the set list by default.
* The slideshow pauses on hover, while it is off screen, in a background tab and while the viewer is open, and stays still for visitors who ask for less motion.

= 0.1.5 =
* Festival date ranges line up with every other date: both numbers start on the same line, with the dash after the first.
* Phones: the row highlight no longer sticks after a tap.
* Tickets with several outlets: a stacked button with a little arrow instead of a number (Settings > Ticket outlets: stacked, arrow only, number, or off).

= 0.1.4 =
* Ticket outlets: add every ticket company a show sells through (Ticketmaster, AXS, See Tickets, DICE, Eventbrite, Twickets and 25 more, or your own). The Tickets button grows into a menu of them on desktop, or opens a slide-up sheet on phones. With one outlet, Tickets goes straight there.
* Outlets are spotted from the link, can be marked sold out, and can carry a note such as "Resale" or "VIP".
* Settings > Ticket outlets: menu or pop-up, phone sheet or pop-up, badge colours, heading, notes, the several-outlets hint and animation, each with an off switch. Upload an outlet's own logo or add your own outlet. Six new colours under Colours > Ticket outlets menu.

= 0.1.3 =
* Block editor: Laminate blocks use your Laminate style in the editor too (with a placeholder where the Pro map goes).

= 0.1.2 =
* Phones: the venue and tour tag wrap beside the I'm going and calendar pills, and the place, time and extras (waitlist, VIP) get the full width below them, so nothing overlaps.
* Long venue names break cleanly instead of running under the pills.

= 0.1.1 =
* Phones and narrow lists: the show time (and price) sit on their own line under the place, the same on every row.
* Buttons play in smoothly as rows appear (no blur jolt on iPhone).

= 0.1.0 =
* First version.

== Credits ==

* The city list used to read your shows is made from [GeoNames](https://www.geonames.org/) data, [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/), shortened for this plugin.
* The Shows screen uses the Inter and Inter Tight fonts, SIL Open Font License 1.1. The licence is in assets/fonts/OFL.txt.
