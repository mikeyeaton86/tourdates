#!/usr/bin/env python3
"""Build the release files for Laminate Tour Dates.

Run from the repository root:

    python3 release/build.py

It makes, in dist/:

  laminate-tour-dates-<version>.zip          Lite, for WordPress.org (upload to SVN trunk, or test-install)
  laminate-tour-dates-pro-<version>.zip      Pro, the installable plugin: upload this to Freemius as a new version
  laminate-tour-dates-pro-<version>-bundle.zip
                                         For buyers who want everything in one download: Pro zip, a copy of Lite,
                                         documentation, licensing

Checks before packing: both plugins' version headers match their constants and the readme's Stable tag,
every PHP file passes `php -l` (when php is installed), and nothing from the exclude list slips in.
Options: --fs-id ID --fs-key pk_... (Freemius, required for a real release), --pro-url URL, --lite PATH and --pro PATH
to build from other folders, --skip-php to skip the lint.
"""
import argparse
import os
import re
import shutil
import subprocess
import sys
import zipfile

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
HERE = os.path.join(ROOT, 'release')

# Never shipped: development tools, VCS and editor files, build leftovers.
EXCLUDE_DIRS = {'.git', '.github', 'node_modules', 'tools', 'tests', '.wordpress-org', '__pycache__', 'gulptasks', 'patches'}
EXCLUDE_FILES = {'.distignore', '.gitignore', '.DS_Store', 'Thumbs.db', 'phpcs.xml', 'phpcs.xml.dist', 'composer.json', 'composer.lock', 'package.json', 'package-lock.json'}
EXCLUDE_EXT = ('.map', '.log', '.orig', '.rej', '.swp')


def fail(msg):
    print('ERROR: ' + msg)
    sys.exit(1)


def header(path, name):
    with open(path, encoding='utf-8') as f:
        m = re.search(r'^\s*\*?\s*' + re.escape(name) + r':\s*(.+)$', f.read(), re.M)
    return m.group(1).strip() if m else ''


def files_of(folder):
    out = []
    for base, dirs, files in os.walk(folder):
        dirs[:] = sorted(d for d in dirs if d not in EXCLUDE_DIRS and not d.startswith('.'))
        for fn in sorted(files):
            if fn in EXCLUDE_FILES or fn.startswith('.') or fn.endswith(EXCLUDE_EXT):
                continue
            out.append(os.path.join(base, fn))
    return out


def lint(folder):
    if not shutil.which('php'):
        print('  (php not found: skipped php -l)')
        return
    bad = []
    for p in files_of(folder):
        if p.endswith('.php'):
            r = subprocess.run(['php', '-l', p], capture_output=True, text=True)
            if r.returncode:
                bad.append(r.stdout.strip() or r.stderr.strip())
    if bad:
        fail('PHP syntax errors:\n' + '\n'.join(bad))


def check(folder, main, const):
    mf = os.path.join(folder, main)
    if not os.path.isfile(mf):
        fail('missing ' + mf)
    v = header(mf, 'Version')
    with open(mf, encoding='utf-8') as f:
        src = f.read()
    m = re.search(r"define\(\s*'" + const + r"',\s*'([^']+)'", src)
    if not m or m.group(1) != v:
        fail('%s: Version header %s does not match %s %s' % (main, v, const, m.group(1) if m else '(missing)'))
    rd = os.path.join(folder, 'readme.txt')
    if os.path.isfile(rd):
        st = header(rd, 'Stable tag')
        if st and st != v:
            fail('%s readme Stable tag %s does not match version %s' % (main, st, v))
    return v


def no_old_names(folder):
    # Names from before the rename to Laminate. One left in the map's geo.min.js once stopped the
    # map outlines loading, without any error on screen.
    bad = []
    for p in files_of(folder):
        if p.endswith(('.php', '.js', '.css', '.json')) and 'freemius' not in p:
            with open(p, encoding='utf-8', errors='ignore') as f:
                if re.search(r'gobotd|gobosite', f.read(), re.I):
                    bad.append(os.path.relpath(p, folder))
    if bad:
        fail('old plugin names left in:\n' + '\n'.join(bad))


def zip_folder(folder, slug, dest, swap=None):
    # swap: {relative path: (old text, new text)} changed in the packed copy only.
    swap = swap or {}
    with zipfile.ZipFile(dest, 'w', zipfile.ZIP_DEFLATED) as z:
        for p in files_of(folder):
            rel = os.path.relpath(p, folder).replace(os.sep, '/')
            if rel in swap:
                with open(p, encoding='utf-8') as f:
                    src = f.read()
                old, new = swap[rel]
                if old not in src:
                    fail('could not set %s in %s' % (old, rel))
                z.writestr(os.path.join(slug, rel), src.replace(old, new, 1))
            else:
                z.write(p, os.path.join(slug, rel))
    return dest


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--lite', default=os.path.join(ROOT, 'laminate-tour-dates'))
    ap.add_argument('--pro', default=os.path.join(ROOT, 'laminate-tour-dates-pro'))
    ap.add_argument('--out', default=os.path.join(ROOT, 'dist'))
    ap.add_argument('--skip-php', action='store_true')
    ap.add_argument('--fs-id', default=os.environ.get('LAMINATE_FS_ID', '48523'),
                    help='Freemius product ID for Laminate Pro, built into the Pro zip')
    ap.add_argument('--fs-key', default=os.environ.get('LAMINATE_FS_KEY', 'pk_7ebb4a715203a3711d7b81c10c4a9'),
                    help='Freemius public key (pk_...). Never the secret key.')
    ap.add_argument('--pro-url', default=os.environ.get('LAMINATE_PRO_URL', 'https://laminatetourdates.com/pricing/'),
                    help='Your Pro sales page, used by the Lite "Get Laminate Pro" button')
    a = ap.parse_args()

    lv = check(a.lite, 'laminate-tour-dates.php', 'LAMTD_VERSION')
    pv = check(a.pro, 'laminate-tour-dates-pro.php', 'LAMTDP_VERSION')
    print('Lite %s, Pro %s' % (lv, pv))
    no_old_names(a.lite)
    no_old_names(a.pro)
    if not a.skip_php:
        lint(a.lite)
        lint(a.pro)

    os.makedirs(a.out, exist_ok=True)
    lswap = {}
    if a.pro_url:
        if not re.match(r'^https://[^\s\'"]+$', a.pro_url):
            fail('--pro-url must be an https:// URL')
        lswap['includes/class-lamtd-admin.php'] = ("'lamtd_pro_url', ''", "'lamtd_pro_url', '%s'" % a.pro_url)
    else:
        print('  WARNING: no --pro-url, so the free plugin hides its "Get Laminate Pro" button.')
    lite_zip = zip_folder(a.lite, 'laminate-tour-dates', os.path.join(a.out, 'laminate-tour-dates-%s.zip' % lv), lswap)
    swap = {}
    if a.fs_id or a.fs_key:
        if not re.match(r'^\d+$', a.fs_id) or not re.match(r'^pk_[A-Za-z0-9]+$', a.fs_key):
            fail('--fs-id must be the numeric product ID and --fs-key the public key (pk_...)')
        swap['includes/lamtdp-freemius.php'] = (
            "define( 'LAMTDP_FS_ID', '' );\n}\nif ( ! defined( 'LAMTDP_FS_KEY' ) ) {\n\tdefine( 'LAMTDP_FS_KEY', '' );",
            "define( 'LAMTDP_FS_ID', '%s' );\n}\nif ( ! defined( 'LAMTDP_FS_KEY' ) ) {\n\tdefine( 'LAMTDP_FS_KEY', '%s' );" % (a.fs_id, a.fs_key))
    else:
        print('  WARNING: no --fs-id/--fs-key, so this Pro build has licences and updates switched off (fine for testing).')
    pro_zip = zip_folder(a.pro, 'laminate-tour-dates-pro', os.path.join(a.out, 'laminate-tour-dates-pro-%s.zip' % pv), swap)

    # Everything in one download (documentation and the free plugin alongside Pro).
    top = 'laminate-tour-dates-pro-%s' % pv
    cc = os.path.join(a.out, '%s-bundle.zip' % top)
    with zipfile.ZipFile(cc, 'w', zipfile.ZIP_DEFLATED) as z:
        z.write(pro_zip, top + '/laminate-tour-dates-pro.zip')
        z.write(lite_zip, top + '/laminate-tour-dates.zip')
        for sub in ('documentation', 'licensing'):
            src = os.path.join(HERE, sub)
            for p in files_of(src):
                z.write(p, os.path.join(top, sub, os.path.relpath(p, src)))
        z.write(os.path.join(HERE, 'README-FIRST.txt'), top + '/README-FIRST.txt')

    for p in (lite_zip, pro_zip, cc):
        with zipfile.ZipFile(p) as z:
            n = len(z.namelist())
        print('  %s  (%d files, %.1f MB)' % (os.path.relpath(p, ROOT), n, os.path.getsize(p) / 1e6))


if __name__ == '__main__':
    main()
