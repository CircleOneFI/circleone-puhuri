=== CircleOne Puhuri Text to Speech ===
Contributors:      teemujonkkari
Tags:              block, tts, audio, accessibility
Requires at least: 7.2
Requires PHP:      8.4
Tested up to:      7.2
Stable tag:        0.3.1
License:           GPL-2.0-or-later
License URI:       https://www.gnu.org/licenses/gpl-2.0.html

Adds a Listen button that reads the post aloud with the Puhuri text-to-speech service. Requires a Puhuri license key.

== Description ==

The plugin adds a block with a Listen button. When a visitor presses it, the button turns into a player that reads the post aloud: play and pause, a seek bar, skips of 15 seconds, four speeds and mute.

The plugin picks the readable text of the post on the server, sends it to the Puhuri service and plays the audio it gets back. The block's Include and Exclude settings choose which parts of the post are read.

Puhuri is a paid service of CircleOne. The button works only on a site that has a Puhuri license key from CircleOne, and without a key visitors do not see it. More about the service (in Finnish): https://circleone.fi/docs/puhuri-esittely.html

== Installation ==

1. Download `circleone-puhuri.zip` from https://github.com/CircleOneFI/circleone-puhuri/releases/latest
1. Install it under Plugins > Add Plugin > Upload Plugin and activate it.
1. Add your license key to `wp-config.php`: `define( 'PUHURI_API_KEY', '...' );`
1. Add the Puhuri block to a post.

If the site has the earlier Puhuri Blocks plugin, deactivate it before activating this one and delete it afterwards. Blocks already on pages keep working.

== Changelog ==

= 0.3.1 =
* An update is offered with a "circleone-signed:" address that only this plugin's own signature check can download. If the plugin is not loaded when the update is installed (deactivated, not network active on a site of a network, wp --skip-plugins), the update fails instead of being installed unchecked.

= 0.3.0 =
* Updates are installed only when their zip carries the maintainer's signature for that release, checked over the downloaded file before WordPress installs it. A release without a signature is not offered, and the zip of an older release attached to a newer one is refused.

= 0.2.2 =
* WordPress's Updates page and the "View details" window now show which WordPress and PHP the plugin requires and which WordPress it is tested with.

= 0.2.1 =
* Security: the listen route reads a post only when the visitor could open it on the site. A password-protected post is read only for a visitor who has given the password, and published content of types that have no pages of their own, such as synced patterns and menus, is not read at all.
* Security: the Include setting takes only simple selectors: tag, class and id selectors, `:not()` with one class or id, the child combinator `>` and at most two descendant combinators in one selector, at most 200 characters in all. Other forms, such as `:has()`, attribute selectors and `:first-child`, now read nothing. Check the Include setting of your blocks if you used them.
* The editor lists the allowed selectors under the Include field.

= 0.2.0 =
* The plugin is now CircleOne Puhuri Text to Speech and installs into the folder `circleone-puhuri`. Deactivate the earlier Puhuri Blocks plugin first and delete it afterwards. The block, its settings and the `PUHURI_API_KEY` constant are unchanged.
* Updates come from the releases of the plugin's GitHub repository and show up in WordPress's updates.
* The player's icons are Phosphor icons.
* The plugin's name and description are in English, with a Finnish translation.
* Requires WordPress 7.2.
* The REST error code for a failed request to the service is now `puhuri_service_error`.

= 0.1.2 =
* Fix: the loading spinner keeps its normal color (the track colored disabled style applies only to player buttons).

= 0.1.1 =
* German (de_DE) and Ukrainian (uk) translations.
* Disabled player buttons match the seek track color.

= 0.1.0 =
* First version: Listen button, REST route and the player.
