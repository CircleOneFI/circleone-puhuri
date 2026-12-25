# CircleOne Puhuri Text to Speech

## The plugin needs a paid Puhuri license from CircleOne

**The plugin reads posts aloud with CircleOne's Puhuri service, which is a paid service. The Listen button works only on a site that has a Puhuri license key from CircleOne.** The code is open (GPL), but without a key visitors do not see the button.

More about the service, taking it into use and pricing (in Finnish): [Puhuri: sisällöt kuunneltavaksi](https://circleone.fi/docs/puhuri-esittely.html)

---

WordPress plugin that adds a Listen button to a post. When a visitor presses it, the button turns into a player that reads the post aloud. The plugin picks the readable text of the post on the server, sends it to the Puhuri service and plays the audio it gets back.

## Requirements

- WordPress 7.2 or newer
- PHP 8.4 or newer (the text is picked with PHP's HTML5 parser `Dom\HTMLDocument`)
- A Puhuri license key from CircleOne
- Node.js 22 or newer, if you develop the plugin

## Installation

1. Download `circleone-puhuri.zip` from the [latest release](https://github.com/CircleOneFI/circleone-puhuri/releases/latest).
2. Install it in the WordPress admin under Plugins > Add Plugin > Upload Plugin and activate it.
3. Add the license key to `wp-config.php`:
   ```php
   define( 'PUHURI_API_KEY', 'your-key' );
   ```
4. Add the **Puhuri** block (category Media) to a post.

Without the key the block prints nothing for visitors, and the editor shows a notice in the block.

After that new versions show up in WordPress's updates. The check asks GitHub for the latest release at most once an hour, and "Check again" asks at once. The repository is public, so the plugin needs no token and has none.

The plugin installs an update only when its zip carries the maintainer's signature, made for exactly that release of this plugin with a key whose public half is in `GitHub_Updater::RELEASE_KEYS`. The signature is checked over the downloaded zip before WordPress installs it, so write access to the repository is not enough to publish an update to sites, and the zip of an older release attached to a newer one is refused. The update's download address has the form `circleone-signed:…`, which only the plugin's own check can fetch: if the plugin is not active when the update is installed (deactivated after the check, a site of a network where it is not network active, `wp --skip-plugins`), the update fails instead of being installed unchecked.

### Moving from the earlier Puhuri Blocks plugin

Version 0.2.0 installs into a new folder, `circleone-puhuri`, so WordPress treats it as a new plugin. On the site:

1. Deactivate the old Puhuri Blocks plugin.
2. Install `circleone-puhuri.zip` and activate it.
3. Delete the old plugin.

The block name, its settings and the `PUHURI_API_KEY` constant are the same, so blocks already on pages keep working. Do not keep the old and the new plugin active at the same time: they define functions with the same names.

## Block settings

By default the whole content of the post is read. The block's sidebar has two settings:

- **Include**: CSS selectors separated by commas, for example `.article, main`. Only the matching elements are read. If nothing matches, or the selector is not valid or not allowed, nothing is read: the plugin never falls back to the whole post.
- **Exclude**: CSS classes separated by commas, for example `ad`. Elements with these classes are left out.

Include takes simple selectors, at most 200 characters in all:

| Allowed | Example |
|---|---|
| tag, class and id selectors, also combined | `main`, `.article`, `#story`, `div.body` |
| `:not()` with one class or id | `article p:not(.meta)` |
| the child combinator `>` | `#story > p` |
| at most two descendant combinators (spaces) in one selector | `.article .body p` |

Other forms read nothing: `:has()`, `:is()`, `:where()`, attribute selectors such as `p[class]`, pseudo-classes such as `:first-child`, the sibling combinators `~` and `+`, and `*`. The setting is evaluated on every listen request, and these forms can take a long time on some content.

These are always left out: `pre`, `code`, `figcaption`, `table`, elements with the class `puhuri-skip` and the Puhuri block itself. To skip a single element, give it the class `puhuri-skip`.

The text is picked from the output of the `the_content` filter, so content that a page builder produces is read too.

## Player

The button turns into a player with these controls:

- play and pause, a seek bar, skips of 15 seconds back and forward
- speeds 1×, 1.25×, 1.5× and 2×, mute, and the elapsed and total time
- the seek bar and the skip buttons stay disabled until the length of the audio is known
- progress and errors are announced to screen readers in a `role="status"` region, and every button has a label

## Language of the speech

The plugin decides the language of each post on the server, in this order: Polylang, WPML, the site's locale. It is sent in BCP 47 form (`fi`, `en-US`). The `puhuri_language` filter overrides it:

```php
add_filter( 'puhuri_language', fn( $lang, $post ) => 'sv', 10, 2 );
```

The text that is read is always the stored text of the post. A translation tool in the visitor's browser does not change it.

## Styling from a theme

Everything adjustable is a `--puhuri-*` custom property on the block:

```css
.wp-block-puhuri-listen {
	--puhuri-color: #c00;                    /* borders, progress, focus ring */
	--puhuri-icon-play: url(own-play.svg);   /* any icon with your own image */
	--puhuri-track-height: 4px;
}
```

| Property | Default | What it sets |
|---|---|---|
| `--puhuri-color` | `currentColor` | borders, progress, the seek bar's thumb, focus ring |
| `--puhuri-icon-play` | Phosphor `play` (fill) | play icon in the button and the player |
| `--puhuri-icon-pause` | Phosphor `pause` (fill) | pause icon |
| `--puhuri-icon-back` | Phosphor `arrow-counter-clockwise` (bold) | skip back, with the number 15 inside |
| `--puhuri-icon-forward` | Phosphor `arrow-clockwise` (bold) | skip forward, with the number 15 inside |
| `--puhuri-icon-volume` | Phosphor `speaker-high` (fill) | sound on |
| `--puhuri-icon-muted` | Phosphor `speaker-x` (fill) | sound muted |
| `--puhuri-icon-loading` | Phosphor `circle-notch` (bold) | spinner while the audio is fetched |
| `--puhuri-icon-size` | `24px` | size of the player's icons |
| `--puhuri-play-icon-size` | `1rem` | size of the circled play and pause icon |
| `--puhuri-border-width` | `2px` | width of the circle's border |
| `--puhuri-radius` | `9999px` | rounding of the buttons and the seek bar |
| `--puhuri-gap` | `0.75em` | gap between the icon and the label, and between the player's buttons |
| `--puhuri-button-padding` | `0.25em 1.25em 0.25em 0.25em` | padding of the Listen button |
| `--puhuri-circle-padding` | `0.5rem` | padding inside the circle |
| `--puhuri-hover-opacity` | `0.7` | opacity under the pointer and while loading |
| `--puhuri-focus-width` | `2px` | width of the focus ring |
| `--puhuri-focus-offset` | `2px` | distance of the focus ring |
| `--puhuri-track-height` | `5px` | height of the seek bar |
| `--puhuri-track-color` | `rgba(128, 128, 128, 0.3)` | unplayed part of the seek bar and disabled buttons |
| `--puhuri-thumb-size` | `16px` | size of the seek bar's thumb |

The icons are drawn as CSS background images, so a replacement icon needs its colour in the image itself. The block sets no bottom margin of its own: the space to the surrounding content is the theme's.

## REST route

`POST /wp-json/puhuri/v1/audio`, public, body `{"post": <id>}`.

| Response | Meaning |
|---|---|
| `200 {"url": ...}` | address of the audio |
| `400 puhuri_no_text` | nothing to read, for example Include matches nothing |
| `404 puhuri_post_not_found` | the post does not exist, or this visitor cannot open it (see below) |
| `500 puhuri_not_configured` | `PUHURI_API_KEY` is missing |
| `502 puhuri_invalid_license` | the service did not accept the key |
| `502 puhuri_quota_exceeded` | the license's quota is used up |
| `502 puhuri_service_error` | the service did not answer or answered with an error |

The route takes only the ID of a post, and reads it only when the visitor could open it on the site: the post is published, its post type has pages of its own, and if it is protected with a password, the visitor has given the password. Everything else gets the same 404.

The Include and Exclude settings are read from the block saved in the post, never from the request, so a visitor cannot have the site read text of their own. The license key stays on the server and never reaches the browser.

## Counting plays

[docs/ga4-tag-manager.md](docs/ga4-tag-manager.md) shows how to count started plays in Google Analytics 4 with Tag Manager.

## Development

```bash
npm install
npm start            # development build that watches for changes
npm run build        # production build into build/
npm run test:php     # PHP tests, no WordPress needed
npm run lint:js
npm run lint:css
npm run plugin-zip   # installable zip (scripts/build-plugin-zip.sh)
```

The PHP tests stub WordPress in `tests/bootstrap.php` and exercise the plugin through its REST route, with the Puhuri service replaced by canned responses.

Source texts are in English. After changing a text, build the plugin and regenerate the translation files with WP-CLI:

```bash
npm run build
wp i18n make-pot . languages/circleone-puhuri.pot --exclude=node_modules,vendor,tests
wp i18n update-po languages/circleone-puhuri.pot languages
# translate the new texts in languages/*.po
wp i18n make-mo languages
wp i18n make-json languages --no-purge
```

## Releasing

A release starts with a pushed tag of the form `vX.Y.Z`:

1. Change the version number in four places: `circleone-puhuri.php` (the `Version` line), `readme.txt` (the `Stable tag` line), `src/listen/block.json` and `package.json` (run `npm install --package-lock-only` so that `package-lock.json` follows).
2. Write the changes under the new version's heading in the Changelog section of `readme.txt`. They become the release notes.
3. Commit and push the version tag:

```bash
git tag v0.2.0
git push origin main v0.2.0
```

4. When the Release workflow has finished, sign and publish the release:

```bash
bin/sign-release.sh v0.2.0
```

The tag starts the workflow `.github/workflows/release.yml`. It checks that the tag points to a commit on `main` and matches all four version numbers, runs the tests, builds the zip and makes a draft GitHub release of it with the software bills of materials. A draft is never offered to sites.

`bin/sign-release.sh` checks that the release is still a draft and that the tag is the pushed tag on `main`. It then builds the zip again on your computer from the tag alone: it exports the tag to a temporary folder, runs `npm ci --ignore-scripts` and `npm run plugin-zip` there and leaves this checkout's `node_modules/` and `build/` alone. The build runs with an empty environment and a temporary home folder, so the dependencies' code gets no SSH agent or tokens through it. It compares that zip with the draft's zip: both must hold the same files with the same bytes, `build/` included, or nothing is signed and the script lists the differences. A clean `npm ci` of the same lock file builds the same `build/` on your computer as in the workflow. It signs its own zip with the key git signs commits with (`ssh-keygen -Y sign`, never bytes downloaded from GitHub), checks the signature with the tag's own `GitHub_Updater`, replaces the draft's zip with its own, uploads `circleone-puhuri.zip.sig` and publishes the release. The software bills of materials stay as the workflow made them. Installed plugins find the new version in their next update check.

The signature means that the maintainer's own build of the tag is byte for byte the workflow's build, and that the maintainer approved exactly this zip for exactly this release of this plugin: sites refuse a zip without it, a zip signed for another release or another plugin, and a zip changed after signing. Write access to the repository alone is not enough to publish an update to sites.

The zip holds only what the plugin needs on a site: the main file, `readme.txt`, `LICENSE`, the icons' license, `build/`, `includes/` and the compiled translations in `languages/`.

Commit messages use the prefixes `feat:`, `fix:`, `docs:`, `chore:`, `refactor:` and `test:`.

### Software bill of materials (SBOM)

Every release carries a software bill of materials in two formats: `sbom-cyclonedx.json` (CycloneDX) and `sbom-spdx.json` (SPDX). They are made from the lock file with npm's own `npm sbom` command.

Dependabot follows the dependencies' vulnerabilities. It proposes version updates two days after a version was published at the earliest, and security updates at once.

## License

GPL-2.0-or-later, see [LICENSE](LICENSE).

The player's icons are from [Phosphor Icons](https://phosphoricons.com) (MIT, see `src/listen/icons/LICENSE-phosphor.txt`).

Copyright (C) 2026 CircleOne / Teemu Jönkkäri
