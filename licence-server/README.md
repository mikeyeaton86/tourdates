# Gobo Pro licence server

A tiny PHP service that checks CodeCanyon purchase codes and hands out updates. It keeps your Envato token off buyers' sites. It is **not** part of the plugin zip.

## What it does

- `verify.php`: the plugin sends the purchase code and the site address. The server asks Envato whether the code is a sale of Gobo Pro. It allows one live site per code, and local or staging sites (`localhost`, `*.local`, `*.test`, `staging.*`, `dev.*`) don't count. Buyers can move a code by pressing "Remove from this site" first.
- `update.php` and `download.php`: they tell activated sites about a new version and give them a signed download link that lasts one hour.

Every Pro feature works without a code. The code only turns on one-click updates and support, which is what Envato's rules expect.

## Set up (about 10 minutes)

1. Make an Envato personal token at https://build.envato.com/create-token/ with the permission "View your items' sales history".
2. Upload this folder to your own site over HTTPS, for example `https://yoursite.com/gobo-licence/`.
3. Make a folder outside the web root that PHP can write to, for example `/home/you/gobo-data`.
4. Create `config.php` next to `lib.php`:

   ```php
   <?php
   define( 'ENVATO_TOKEN', 'your-token' );
   define( 'GOBO_ITEM_ID', '12345678' );            // your CodeCanyon item ID
   define( 'GOBO_DATA_DIR', '/home/you/gobo-data' );
   define( 'GOBO_ZIP', '/home/you/gobo-data/gobo-tour-dates-pro.zip' );
   define( 'GOBO_VERSION', '1.0.0' );
   define( 'GOBO_TESTED', '7.2' );
   ```

5. Point the plugin at it when you build the release:

   ```
   python3 release/build.py --licence-api https://yoursite.com/gobo-licence
   ```

   That writes the address into the Pro zip (`GOBOTDP_Licence::DEFAULT_API`). A site can still override it with `define( 'GOBOTDP_LICENCE_API', '...' );` in wp-config.php.
6. Upload `dist/gobo-tour-dates-pro-<version>.zip` to the `GOBO_ZIP` path.

To release an update, upload the new zip, then change `GOBO_VERSION`. Sites see the update within 12 hours.
