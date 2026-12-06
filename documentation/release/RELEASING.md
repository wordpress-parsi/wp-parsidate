# Releasing Parsi Date

Parsi Date is published on WordPress.org from the plugin's SVN repository:

```
https://plugins.svn.wordpress.org/wp-parsidate/
├── assets/           # Directory banners, icons, screenshots (not part of the ZIP)
├── tags/6.6.2/       # The exact files users download for 6.6.2
└── trunk/            # The development version shown on the "Development" tab
```

A release is built locally with `bin/build-release.php` and then committed to
SVN with TortoiseSVN. Nothing is published automatically.

## 1. Prepare the source release

1. Set `Version:` in `wp-parsidate.php` and `Stable tag:` in `readme.txt` to the
   new version.
2. Add the `= x.y.z =` changelog entry to `readme.txt`. `ReleaseTest` fails
   without it.
3. Run both test suites:

   ```bash
   composer test
   npm run test:js
   ```

4. Commit the release and create the Git tag, then push it:

   ```bash
   git tag 6.6.2
   git push origin master 6.6.2
   ```

   The tag reruns both suites in GitHub Actions as a final check.

## 2. Build the release directory

Requirements: PHP 7.4+ (the plugin's minimum), Composer 2, Git, and the
`zip` extension for the optional installable ZIP. Composer must be on `PATH`;
set `COMPOSER_BINARY` if it lives somewhere else.

From the plugin checkout:

```bash
php bin/build-release.php
```

Or, through Composer:

```bash
composer build-release
```

The version is read from the plugin header, so there is no version argument to
forget. You can still pass it explicitly; it must match the header:

```bash
php bin/build-release.php 6.6.2
```

Other options:

| Option | Meaning |
| --- | --- |
| `--output=DIR` | Write the build somewhere other than `dist/`. |
| `--force` | Replace an existing build for the same version. |
| `--no-zip` | Build the folder only; skip the installable ZIP. |

The script:

- refuses to run on a dirty Git working tree, so the build matches a commit;
- checks that the plugin header, `Stable tag`, and changelog agree;
- copies **only Git-tracked files** and applies `.distignore` (so `.git`,
  `node_modules`, tests, source SCSS/TypeScript, `types/`, docs, and local
  tooling never ship);
- runs `composer install --no-dev --optimize-autoloader` in a staging copy, not
  in the checkout, so `vendor/` keeps PHPUnit for the next test run;
- keeps `composer.json` and `composer.lock` in the release, as the
  WordPress.org plugin team recommends, and removes the empty `vendor/bin`;
- fails if `vendor/phpunit`, `vendor/yoast`, or any `phpunit`/`yoast` reference
  remains in the Composer autoloader;
- lints every shipped plugin PHP file with `php -l` (vendor is skipped);
- writes:

```
dist/6.6.2/                       # copy these files into the SVN tag
dist/wp-parsidate-6.6.2.zip       # installable test build (wp-parsidate/ inside)
```

You can install the ZIP on a test site before publishing. The build never
modifies the Git checkout.

## 3. Publish to WordPress.org SVN

The examples below use a local SVN checkout at `D:\WorkSpaces\wp\wp-parsidate`
and TortoiseSVN. Adjust the path if your checkout lives elsewhere.

### 3a. Recommended: update trunk, then copy trunk to the tag

This is the standard WordPress.org flow and uploads the plugin once, then lets
SVN copy it to the tag on the server.

1. **Update the working copy.** Right-click the SVN root
   (`D:\WorkSpaces\wp\wp-parsidate`) → **SVN Update**. Resolve any conflicts
   before continuing.
2. **Replace the contents of `trunk`.** Open `trunk` in Explorer, select
   everything inside it (not the `trunk` folder itself), right-click →
   **TortoiseSVN → Delete**. Then copy the **contents** of `dist\6.6.2\` into
   `trunk` (not the `6.6.2` folder itself).
3. **Add the new files.** Right-click `trunk` → **TortoiseSVN → Add...** and
   select any files reported as unversioned.
4. **Commit trunk.** Right-click `trunk` → **SVN Commit...**. Review the list:
   changed files, added files, and deletions should all be there. Message:
   `6.6.2`. Click **OK**.
5. **Create the tag from trunk.** Right-click the SVN root →
   **TortoiseSVN → Branch/Tag...**:
   - **To URL:** `https://plugins.svn.wordpress.org/wp-parsidate/tags/6.6.2`
   - Select **HEAD revision in the repository** as the source (trunk was just
     committed).
   - Message: `Tag 6.6.2`.
   - Click **OK**. This is a server-side copy; the plugin is not uploaded
     again.
6. **Verify.** Right-click the SVN root → **SVN Update**, then open
   `tags\6.6.2` and confirm `wp-parsidate.php`, `readme.txt`, `inc/`,
   `assets/`, `languages/`, `LICENSE`, `composer.json`, `composer.lock`, and
   `vendor/` are there, and that `tests/`, `node_modules/`, and `types/` are
   not.

### 3b. Tag only

Use this only when you cannot update trunk. WordPress.org serves the tag, so it
still publishes, but `trunk` will lag behind.

1. Create the folder `tags\6.6.2` in Explorer.
2. Copy the **contents** of `dist\6.6.2\` into it.
3. Right-click the new tag folder → **TortoiseSVN → Add...** → **OK**.
4. Right-click it → **SVN Commit...**, message `6.6.2`, **OK**.

### Notes

- Never edit a published tag. If a release is broken, bump the version and
  publish a new tag.
- The `assets/` folder at the SVN root is separate from the plugin ZIP. Commit
  new banners, icons, or screenshots there when they change.
- WordPress.org usually picks up the new version within a few minutes. Check
  the plugin page and the "Development" tab afterwards.
- If you install the SVN command-line client later, the equivalent steps are
  `svn add --force trunk`, `svn commit trunk -m "6.6.2"`, and
  `svn copy ^/trunk ^/tags/6.6.2 -m "Tag 6.6.2"`.

## Troubleshooting

**`The working tree has uncommitted changes`**
Commit the version bump and changelog first. The build intentionally uses only
committed state.

**`Version ... does not match the plugin header`**
Pass no version argument and let the script read the header, or update the
`Version:` header, `Stable tag:`, and changelog so they all match.

**`Composer is not available`**
Install Composer and make sure `composer` is on `PATH`, or set
`COMPOSER_BINARY` to the executable, for example
`set COMPOSER_BINARY=C:\ProgramData\ComposerSetup\bin\composer.bat` on Windows.

**`vendor/phpunit still exists` / `autoload_files.php still references PHPUnit`**
Composer did not remove the dev packages. Delete `dist/<version>/` and rebuild.
Make sure `composer.lock` is current (`composer update --lock` if needed).

**The build exists**
Pass `--force` to replace `dist/<version>/` and the ZIP.

**The ZIP does not install**
The ZIP must contain a top-level `wp-parsidate/` folder. The script creates it
that way; if you build a ZIP by hand, keep that structure.
