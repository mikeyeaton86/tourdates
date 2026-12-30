=== Laminate Tour Dates Pro ===
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Requires Plugins: laminate-tour-dates
Stable tag: 0.1.27
License: GPLv2 or later

Pro add-on for Laminate Tour Dates. Needs the free Laminate Tour Dates plugin.

== Description ==

= A/B tests of your saved styles =

Find out which look sells more tickets. Save two or three styles in Laminate > Look, then start a test in Laminate > Look > A/B tests. Visitors are split at random between the styles and keep seeing the same one. Laminate counts how many people in each group click a ticket button, tells you when one style is clearly ahead, and switches your whole site to the winner in one click.

* Works with page caching: the style is picked in the visitor's browser.
* Logged-in visitors (you) are not counted.
* Add `?laminate_style=style-b` to a page address to see a particular style without counting.
* Use it with the block's "A/B test (Pro)" setting or `[laminate_tour_dates ab="Test name"]`.

= 3D tour globe =

A tilted 3D globe of your tour sits above the tour list, drawn as fine land dots in your own colours, with the number of shows, countries and your next show set large in the space beside it. Each show stands up from the globe as a thin pin coloured by ticket status (festivals are rounded squares), and the route arcs between them in your gradient. The globe follows the tour buttons and filters, so fans only see the dates they picked. Fans can drag to turn it, zoom with the buttons, a pinch or a trackpad, and tap a pin to see the show. "Play the tour" flies from stop to stop. Motion is switched off for visitors who ask their device for reduced motion.

Laminate finds each show on the map from its venue, city and country when you save it, and you can type the exact spot under "Map location". To place shows you already have, use "Find them on the map" on the Shows screen. Place lookups use OpenStreetMap's Nominatim service and send only the venue, city and country.

Under Tour dates > Tour map you can choose the map area: the whole world as a globe, one continent, or one country (for example just the UK), with a live preview. A continent or country shows on its own, tilted in 3D, with the shows inside it. Set a different area on one list with `[laminate_tour_dates map_area="GB"]` or `map_area="europe"`, or in the block settings.

Hide the map on one list with `[laminate_tour_dates map="no"]`, or switch off "Show map" on the block.

= Street map on show pages =

An upcoming show's page has a street map around the venue, in the colours of your look, with zoom, directions and a link to Google Street View. For a big map on top of the page, choose the Map layout in Look > Layout > Show page. The map's pictures come from OpenStreetMap (tile.openstreetmap.org) when a fan scrolls to it, so OpenStreetMap receives the fan's IP address ([privacy policy](https://osmfoundation.org/wiki/Privacy_Policy)). Switch the map off under Look > Show or hide. A show found only by its city shows an area instead of a pin; set the exact spot from the show, under Map location.

= Tour alerts and your email list =

A "Get tour alerts" box sits under your tour list (turn it off for one list with `alerts="no"`, or place it anywhere with `[laminate_alerts]`). Fans give their email and, if they like, their city. Every sign-up is confirmed by email first, and every alert has a one-click unsubscribe link.

Laminate then sends alerts on its own:
* When you add a show, fans within 100 km of it hear about it (you set the distance).
* On show pages where tickets aren't on sale yet, fans can tap "Notify me" and get an email the moment tickets go on sale.

Under Laminate > Fans you can see your list, which cities your fans are in and what's been sent. You can write to everyone, to fans near one show or to a super-fan level, use your own HTML, see the email as fans will, send yourself a test, and download the list as a CSV. Emails use your Laminate colours. The list stays in your own WordPress database, and WordPress's privacy export and erase tools include it. For big lists, use an SMTP or email sending plugin so alerts reach inboxes.

= Fan photos, memories and "I was there" =

From show day, a show page asks "Were you there?". Fans can tap "I was there" and add their photos and a memory of the night. Nothing goes on your site until you approve it under Laminate > Fans > Fan uploads, where a bubble shows how many are waiting. You choose how long uploads stay open after a show (30 days to start), how many photos a fan can add at once, and the largest file size. You can also get an email when new photos arrive.

Photos are resized to 2400px and saved without hidden location data. Fans give only a first name, their IP address isn't kept, and they tick a box to confirm the photos are theirs. Memories are stored as WordPress comments of their own type, so WordPress's privacy export and erase tools include them.

= Streaming links in the Songbook =

Give each song links to Spotify, Apple Music, YouTube, YouTube Music, Amazon Music, TIDAL, Deezer, SoundCloud, Bandcamp or any other site. Fans get a slim "Listen on" row right under the song title, or pick text links, one Listen button or big buttons instead, in your own colours. They are plain links: nothing plays on your site and nothing loads from those services.

To add many at once, use "Add lots of links at once" in Laminate > Music. An Apple Music album link fills in every song on the album. When you press "Match links to songs", your site sends the links you pasted to the service they belong to (Spotify, YouTube, SoundCloud, Deezer, TIDAL, or Apple's iTunes lookup) to get each title. Nothing about you or your fans is sent.

= No Laminate branding =

With Pro active, the "Made with Laminate" badge, the mark on share cards and the upgrade prompts are gone.

More Pro features (map, alerts, fan features, merch shop sync, fan insights) are on the way.

== Service logos ==

The files in assets/logos are the services' own artwork, made smaller. They belong to their owners and are not covered by this plugin's licence. Follow each service's brand rules when you use them. Apple and Apple Music are trademarks of Apple Inc., registered in the U.S. and other countries and regions.

== Changelog ==

= 0.1.27 =
* The street map on show pages is calmer in dark designs, so the pin stands out.
* Shows placed by an older version are looked up again in the background, so the map points at the venue and not just the city.

= 0.1.26 =
* New: a street map on upcoming show pages, in the colours of your look. Fans can zoom, drag, open directions or look around in Street View. Needs Laminate Tour Dates 0.1.26.
* New: the Map layout for show pages, with a big street map on top.
* The social wall now builds hype before a show: it sits high on the page, and until fans post for that city it fills with the best posts you approved from other shows, each with its city on it. You can switch this off.
* Songs you might hear is shorter, and Start a squad no longer competes with Buy tickets.

= 0.1.25 =
* Boxes on the Tour map, Social wall, Fan insights and Songbook screens have their names beside them.
* Emails, show day and fan profiles write Canada out, so "Toronto, CA" no longer reads like California (needs Lite 0.1.23).
* Fixed: the list of fans on Fan insights stayed blank on phones.

= 0.1.24 =
* Every Pro screen now has the new Laminate design and sits in the same menu. Fans holds your list, emails, uploads, insights, social wall, squads and giveaways. Music holds the Songbook. The tour map and A/B tests are under Look. Needs Laminate Tour Dates 0.1.21.
* New: write to your fans with a live preview on a phone or a computer. Send to everyone, to fans near one show, or to a super-fan level.
* New: use your own HTML for an email. Laminate takes out anything unsafe and adds the unsubscribe link if there isn't one.
* Drop in each fan's first name or city, and your next three dates.
* VIP packages, presale codes, show day, set list votes, hashtags and map spots are edited on a Laminate screen, opened from the show.
* The Songbook has a card for each song, a search box and its own colour picker.
* Move, rename or hide the Pro sections too, in Look > Layout.

= 0.1.23 =
* Fans and Music have a place in the new Shows screen (Laminate Tour Dates 0.1.20), with a count of fan photos and memories waiting for you.
* Shows you add there are found on the tour map in the background, so saving doesn't wait for the lookup.

= 0.1.22 =
* The new Customize button (Laminate Tour Dates 0.1.18) can restyle the tour map too: terrain, lines, dot size, glow and every map colour, drawn live on your page.

= 0.1.21 =
* The tour map can rewrite its dates while the page is open, so live style previews (such as the Laminate demo) keep the map in step with the date format.

= 0.1.20 =
* Fix: the Solid land and Realistic map styles showed blocky squares instead of smooth coastlines.
* Fix: zooming in on the dotted world map shows finer dots again.
* The map never shows squares while the outlines load.

= 0.1.19 =
* Songbook: more room around the "Listen on" links, lined up with the song title, and softer corners. Pick soft, fully round, square or your button corners in Laminate > Songbook.

= 0.1.18 =
* Songbook: the streaming links are lighter and sit right under the song title, on one line. On phones the line swipes sideways when there are many.
* Pick their look in Laminate > Songbook: soft chips, text links, one Listen button or big buttons, each in your own colours.
* Show each service's logo and name, its logo only, or its name only. Logos come light or dark: Laminate picks the one that suits your design, or you can choose. Spotify, Apple Music, YouTube, SoundCloud, TIDAL and Bandcamp are built in, and you can add your own approved file for any service.

= 0.1.17 =
* Songbook: songs, albums, EPs and singles can have a link for each streaming service, shown to fans as "Listen on" buttons. The old Listen links are kept and get the name of their service.
* Add lots of links at once: paste a list and Laminate matches each link to its song. An Apple Music album link fills in the whole album.
* Switch the buttons off, or any one service, and choose which comes first in Laminate > Songbook.
* Songbook labels and headings keep their size and weight on sites that use the theme's own fonts.

= 0.1.16 =
* The big hashtag on past shows is sized to stay on one line. When it is too long for the screen it wraps between words, never in the middle of one.

= 0.1.15 =
* Songs in a past show's set list now open that song in the Songbook. Songs that aren't in the Songbook stay as plain text. Switch the links off, choose the underline and set their colours in Laminate > Songbook.
* The Songbook page is found by itself when you add [laminate_songbook] to a page, or pick it in Laminate > Songbook. "Open the Songbook" on upcoming shows uses it too.
* Fix: on sites with a passcode, hidden shows could appear in the Songbook for fans without the code for up to an hour.

= 0.1.14 =
* The running order now lives in Laminate Tour Dates (free, 0.1.14), in its own box on each show, and appears on upcoming and past show pages. The Tonight panel still brings it to life on the day. Running orders you already typed are moved over for you and stay hidden until show day, as before.
* Tonight panel: support acts can link to their own site.

= 0.1.13 =
* The tour map, fan profiles, squads, giveaways, Songbook, social wall, presales and alert emails use the date format picked in Laminate > Settings > Dates (needs Laminate Tour Dates 0.1.13).

= 0.1.12 =
* Play the tour: city names fade in letter by letter in place, with no sliding or scaling, so they never wobble.
* Songbook: the play percentages count up as their bars fill, and the rings count up when a song is opened.
* Fan insights: the stats count up when the page opens, and the city bars, gap meters and growth line play in as each card scrolls into view.

= 0.1.11 =
* Street map zoom is seamless: the street tiles load before the flight, the venue stays centred all the way down, and the land dots melt into the streets with no blank or blocky frames.

= 0.1.10 =
* Freemius paid slug renamed to laminate-tour-dates-pro-premium.

= 0.1.9 =
* A/B test CSS now loads through WordPress's style queue. Fixed a stray quote on the alerts form.
* Pro no longer hides the share-card mark itself: it's a Lite setting, off by default.

= 0.1.8 =
* Past shows: the social wall becomes the show's own page of fan posts. The show hashtag is the headline (big, in your gradient, tap to copy), with how many photos and videos came from how many fans, and Instagram / TikTok buttons. The first post shows large.
* On past shows the wall sits straight after the band's photos, and approved fan uploads go in the wall instead of being mixed into the band's photos, so the Showcase stays the band's own.
* Social wall > Settings > Past shows: big hashtag headline on/off, first post large on/off, and where the wall goes (after your photos, or your Show pages order).

= 0.1.7 =
* Phones: in list rows the show time starts where the place name starts, after the map pin.

= 0.1.6 =
* Tour map: Play the tour no longer gets slower with every stop (each stop was starting an extra animation loop), and zoomed-in land dots only draw what is on screen.
* Tour map position: above the list, beside it on wide screens (the map stays in view as fans scroll), or below. Setting in Tour map, or map_pos="side" on one list. Themes with a fixed header can set the CSS variable --lamtdp-sticky-top (default 16px) so the side map clears it.
* Tour alerts: new pop-up look (default): a slim strip under the list opens the sign-up in a frosted pop-up (a bottom sheet on phones). Menu links to #laminate-alerts open it from anywhere; [laminate_alerts look="button"] for a button on its own. The full box is still an option.
* City votes: the board shows the top 30 cities with a "Show 70 more" button (both numbers are settings).
* Social wall: even rows by default (every card the same size, lined up; masonry is an option), 24 posts per page, more space around See more posts, and new posts rise in smoothly while the wall grows.

= 0.1.5 =
* Emails to fans come from your name, never "WordPress": new From name, From address and Replies go to settings (Fans & alerts). The address defaults to your admin email when it is on your own domain, otherwise no-reply@ your domain so mail stays out of spam.
* Email design: your logo (or your site logo) at the top, gradient strip on/off, and a "Save and send me a test email" button. Sign-in and fan pass emails say why they were sent and no longer show an Unsubscribe link.
* Squads join the fan profile: joining or starting a squad while signed in adds it to the profile, and squads joined before signing in come along when the fan signs in, even if the email link opens in another browser.

= 0.1.4 =
* Social wall: a new full wall layout (default) with a dense masonry grid, fan avatars, likes and comments, a live "latest post" line, a "N new posts" pill as approved posts arrive, and "See more posts". Videos play muted in the wall as they scroll into view, with sound in the story viewer. The swipe row stays: Social wall setting Layout, or [laminate_social layout="rail"].
* Instagram: reels are saved to the media library so they keep playing after Instagram's links expire; likes and comments counts are kept up to date.
* List rows: the map pin sits inside the place line at the same height as the text; the waitlist pill gets its own line.

= 0.1.3 =
* Squads: joining works on hosts with page caching (SiteGround and others); fan data from Pro's REST API is never cached.
* List rows: the map pin leads the place line instead of wrapping onto its own line.

= 0.1.2 =
* Plugin Check clean-up: Tested up to header, notes on database queries and translations.

= 0.1.1 =
* Licences and updates through Freemius.
* The fan club box no longer shows twice next to the fan profile.
* Fixed set list voting warnings.

= 0.1.0 =
* A/B tests of saved styles.
* Removes Laminate branding.

== Credits ==

The globe's land dots are made from Natural Earth data (public domain) via the world-atlas package (ISC licence). Place search uses OpenStreetMap Nominatim, data © OpenStreetMap contributors (ODbL).
