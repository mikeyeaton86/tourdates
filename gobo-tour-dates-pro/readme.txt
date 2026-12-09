=== Gobo Tour Dates Pro ===
Requires at least: 6.5
Requires PHP: 7.4
Requires Plugins: gobo-tour-dates
Stable tag: 0.1.0
License: GPLv2 or later

Pro add-on for Gobo Tour Dates. Needs the free Gobo Tour Dates plugin.

== Description ==

= A/B tests of your saved styles =

Find out which look sells more tickets. Save two or three styles in Gobo > Settings > Saved styles, then start a test in Gobo > A/B tests. Visitors are split at random between the styles and keep seeing the same one. Gobo counts how many people in each group click a ticket button, tells you when one style is clearly ahead, and switches your whole site to the winner in one click.

* Works with page caching: the style is picked in the visitor's browser.
* Logged-in visitors (you) are not counted.
* Add `?gobo_style=style-b` to a page address to see a particular style without counting.
* Use it with the block's "A/B test (Pro)" setting or `[gobo_tour_dates ab="Test name"]`.

= Animated tour map =

A map of your tour sits above the tour list. Pins are coloured by ticket status, and festivals show as rounded squares. A route joins your shows in date order. The map follows the tour buttons and filters, so fans only see the dates they picked. Fans can zoom with the buttons, a pinch or a trackpad, drag to move around, and tap a pin to see the show. "Play the tour" travels the route stop by stop.

Gobo finds each show on the map from its venue, city and country when you save it, and you can type the exact spot under "Map location". To place shows you already have, use "Find them on the map" on the Shows screen. Place lookups use OpenStreetMap's Nominatim service and send only the venue, city and country.

Hide the map on one list with `[gobo_tour_dates map="no"]`, or switch off "Show map" on the block.

= Fan photos, memories and "I was there" =

From show day, a show page asks "Were you there?". Fans can tap "I was there" and add their photos and a memory of the night. Nothing goes on your site until you approve it under Tour dates > Fan uploads, where a bubble shows how many are waiting. You choose how long uploads stay open after a show (30 days to start), how many photos a fan can add at once, and the largest file size. You can also get an email when new photos arrive.

Photos are resized to 2400px and saved without hidden location data. Fans give only a first name, their IP address isn't kept, and they tick a box to confirm the photos are theirs. Memories are stored as WordPress comments of their own type, so WordPress's privacy export and erase tools include them.

= No Gobo branding =

With Pro active, the "Made with Gobo" badge, the mark on share cards and the upgrade prompts are gone.

More Pro features (map, alerts, fan features, merch shop sync, fan insights) are on the way.

== Changelog ==

= 0.1.0 =
* A/B tests of saved styles.
* Removes Gobo branding.

== Credits ==

The world map is made from Natural Earth data (public domain) via the world-atlas package (ISC licence). Place search uses OpenStreetMap Nominatim, data © OpenStreetMap contributors (ODbL).
