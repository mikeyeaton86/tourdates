# Laminate launch checklist

Two products:

- **Laminate Tour Dates (Lite)**: free, on WordPress.org. Brings in buyers for Pro.
- **Laminate Tour Dates Pro**: a paid add-on with a one-time licence, sold on the Laminate website through **Freemius**. Freemius runs checkout, tax (it's the merchant of record), licence keys, downloads and automatic updates. Fee: 6.1% + $0.50 per sale. Features never depend on the licence.

Steps marked **(you)** need your accounts or decisions; everything else is ready in the repo.

## 1. Before you launch

1. **(you)** Merge PR 5 (Lite), then PR 6 (Pro).
2. **(you)** WordPress.org account. Done: the readme lists `goboapp`.
3. **(you)** The domain and website. The website thread is building it, including the Freemius checkout button.
4. **(you)** The sample tour's merch photos (`laminate-tour-dates/assets/sample/`) ship inside the free plugin. Confirm you have the right to redistribute them, or swap in your own or CC0 ones.
5. **(you)** Test once on a real site: WordPress 7.2, a few popular themes (Astra, Kadence, GeneratePress, Hello Elementor, Twenty Twenty-Five), Elementor and WooCommerce. Install the **Plugin Check** plugin from WordPress.org and run it on both plugins. Tell Claude what it flags.

## 2. Freemius setup (Pro)

1. **(you)** Sign up at freemius.com as a seller, then add a product: WordPress Plugin, **paid plans only**, free plan **off**, analytics **off**.
   - Store title: Laminate. Plugin title: Laminate Tour Dates Pro. Slug: `laminate-tour-dates-pro`. Icon: `freemius-icon-300x300.png`.
2. Done: product ID 48523 and the public key are built in by default (`--fs-id` / `--fs-key` override them). Never share the Secret Key.
3. **(you)** Plans › add one plan ("Pro") with **lifetime** pricing only (no monthly or annual), for example 1 site / 5 sites / unlimited. Suggested: $49 / $99 / $199.
4. **(you)** Fill in payout details and the store's support email.

## 3. Build the release files

From the repository root:

```
python3 release/build.py   (Freemius keys and https://laminatetourdates.com/pricing/ are built in)
```

This checks versions and PHP syntax, then writes to `dist/`:

| File | Use |
|---|---|
| `laminate-tour-dates-0.1.0.zip` | WordPress.org submission (Lite). Its "Get Laminate Pro" button opens `--pro-url`. |
| `laminate-tour-dates-pro-0.1.0.zip` | Upload to Freemius (Deployment). Buyers download it from Freemius. |
| `laminate-tour-dates-pro-0.1.0-bundle.zip` | Optional extra download: both plugins, documentation, licensing, README-FIRST. |

Then **(you)** in Freemius go to Deployment, upload the Pro zip and set it to Released.

## 4. WordPress.org (Lite)

1. Go to https://wordpress.org/plugins/developers/add/, upload `dist/laminate-tour-dates-0.1.0.zip` and accept the guidelines. Check the slug it shows is `laminate-tour-dates`. If it differs, tell Claude before going further, because the text domain must match.
2. Wait for the review email. It usually takes a few weeks. Reply from the same email address. If they ask for changes, forward the email to Claude.
3. Once approved, upload with SVN:
   ```
   svn co https://plugins.svn.wordpress.org/laminate-tour-dates laminate-svn
   cd laminate-svn
   unzip ../dist/laminate-tour-dates-0.1.0.zip && cp -R laminate-tour-dates/* trunk/ && rm -rf laminate-tour-dates
   cp -R ../.wordpress-org/* assets/        # banners, icons, screenshots, blueprints/
   svn add --force trunk assets
   svn cp trunk tags/0.1.0
   svn ci -m "Laminate Tour Dates 0.1.0" --username goboapp
   ```
4. Check the listing page: banner, icon, screenshots, and the **Live Preview** button (it uses `assets/blueprints/blueprint.json` and loads the sample tour).

## 5. Selling page

The website thread puts the Freemius checkout on the Pro page. Material for that page: `release/listing/sales-page-copy.html` (feature copy), `release/listing/images/inline-preview-590x300.jpg`, the buyer documentation (`release/documentation/index.html`) and, at the end, the promo video.

Test a real purchase once (Freemius has a sandbox mode): buy, get the email, install the Pro zip on a site, enter the key at Laminate › Pro licence, and check that an update shows on the Plugins screen after you release a test version.

## 6. Every update after launch

1. Bump the version in the plugin header, the version constant (`LAMTD_VERSION` / `LAMTDP_VERSION`) and `Stable tag` in readme.txt, and add a changelog line. The build stops if these don't match.
2. Run the same build command as in step 3.
3. Lite: copy into SVN `trunk/`, `svn cp trunk tags/X.Y.Z`, commit.
4. Pro: upload the new Pro zip in Freemius › Deployment and release it. Buyers with an active licence get it on their Plugins screen.
