# Arc Tour Dates

A WordPress plugin for tour dates, built for bands, comedians and theatre companies.

- `arc-tour-dates/` is **Arc Lite**, the free plugin for WordPress.org.
- Arc Pro will be a separate add-on plugin for CodeCanyon. It hooks into Lite (`arctd_loaded`, and it declares `arctd_pro_loaded`), so Lite never contains locked Pro code.

## Try it

1. Copy `arc-tour-dates/` into `wp-content/plugins/` and activate it.
2. Add tours under **Arc → Tours** and shows under **Arc → Add show**.
3. Add the **Arc tour dates** block (or `[arc_tour_dates]`) to a page.

## Shortcode options

| Option | Values | Default |
| --- | --- | --- |
| `when` | `upcoming`, `past` | `upcoming` |
| `tour` | a tour slug, or `festivals` | everything |
| `limit` | number, 0 for all | 0 |
| `chips` | `yes`, `no` (tour buttons) | `yes` |
| `filters` | `yes`, `no` | `yes` |

## Code standards

PHP follows the WordPress Coding Standards (`phpcs --standard=WordPress`).
