# Gobo Tour Dates

A WordPress plugin for tour dates, built for bands, comedians and theatre companies.

- `gobo-tour-dates/` is **Gobo Lite**, the free plugin for WordPress.org.
- Gobo Pro will be a separate add-on plugin for CodeCanyon. It hooks into Lite (`gobotd_loaded`, and it declares `gobotd_pro_loaded`), so Lite never contains locked Pro code.

## Try it

1. Copy `gobo-tour-dates/` into `wp-content/plugins/` and activate it.
2. Add tours under **Gobo → Tours** and shows under **Gobo → Add show**.
3. Add the **Gobo tour dates** block (or `[gobo_tour_dates]`) to a page.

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
