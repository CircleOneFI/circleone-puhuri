#!/usr/bin/env bash
# Signs the draft release the release workflow made for a tag, and publishes it.
#
#   bin/sign-release.sh v0.3.0
#
# Sites install an update only when its zip carries a signature of a key in
# GitHub_Updater::RELEASE_KEYS for that release, so this runs on the
# maintainer's computer with the key git signs commits with. It builds the zip
# here from the tag (npm ci and npm run plugin-zip in a temporary folder, as
# the workflow does), signs that zip, never bytes from GitHub, and replaces
# the draft's zip with it. Outside build/ the workflow's zip must hold the same
# files with the same bytes. Inside build/ the two builds differ (webpack on
# Linux and on a Mac), so those differences are only listed.
set -euo pipefail
cd "$(dirname "$0")/.."

tag="${1:?usage: bin/sign-release.sh vX.Y.Z}"
repo="CircleOneFI/circleone-puhuri"
slug="circleone-puhuri"
namespace="circleone-puhuri-release"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT

if [ "$(gh release view "$tag" --repo "$repo" --json isDraft --jq .isDraft)" != "true" ]; then
	echo "$tag is not a draft release. A published release cannot be changed: release a new version." >&2
	exit 1
fi

commit="$(git rev-parse "$tag^{commit}")"
remote="$(git ls-remote origin "refs/tags/$tag^{}" "refs/tags/$tag" | tail -1 | cut -f1)"
if [ "$commit" != "$remote" ] || ! git merge-base --is-ancestor "$commit" main; then
	echo "$tag here ($commit) is not the pushed $tag ($remote) on main." >&2
	exit 1
fi

# Build the zip from the tag alone, away from this checkout's node_modules and build/.
mkdir "$work/src"
git archive "$tag" | tar -x -C "$work/src"
echo "Building $slug.zip from $tag with Node $(node --version) (the workflow uses Node 24)."
# Dependency code runs in this build: give it no signing agent, no tokens and
# not the real home directory (npm keeps its cache), and run no install scripts.
mkdir "$work/home"
build_env=( env -i "PATH=$PATH" "HOME=$work/home" "npm_config_cache=$HOME/.npm" "LANG=${LANG:-C}" )
( cd "$work/src" && "${build_env[@]}" npm ci --ignore-scripts --no-audit --no-fund && "${build_env[@]}" npm run plugin-zip )

gh release download "$tag" --repo "$repo" --pattern "$slug.zip" --dir "$work/release"
mkdir "$work/released" "$work/local"
unzip -q "$work/release/$slug.zip" -d "$work/released"
unzip -q "$work/src/$slug.zip" -d "$work/local"

outside_build() {
	( cd "$1" && find . ! -type d ! -path "./$slug/build/*" | LC_ALL=C sort )
}
if ! diff <(outside_build "$work/released") <(outside_build "$work/local") >"$work/lists.diff"; then
	echo "The zip of the draft release holds other files than $tag built here. Not signed:" >&2
	cat "$work/lists.diff" >&2
	exit 1
fi
changed=""
while IFS= read -r file; do
	if ! cmp -s "$work/released/$file" "$work/local/$file"; then
		changed="$changed  $file"$'\n'
	fi
done < <(outside_build "$work/local")
if [ -n "$changed" ]; then
	printf 'These files of the draft release differ from %s built here. Not signed:\n%s' "$tag" "$changed" >&2
	exit 1
fi
if ! diff -rq "$work/released/$slug/build" "$work/local/$slug/build" >"$work/build.diff" 2>&1; then
	echo "For information: build/ differs between the workflow's zip and the one built here, which is signed:"
	cat "$work/build.diff"
fi

key="$(git config --get user.signingkey)"
case "$key" in
	ssh-*) printf '%s\n' "$key" > "$work/key.pub" ;;
	*) cp "${key/#\~/$HOME}" "$work/key.pub" ;;
esac
signer="$(git config --get gpg.ssh.program || echo ssh-keygen)"
# No extension: ssh-keygen appends .sig, some signers replace the extension.
cp "$work/src/$slug.zip" "$work/payload"
"$signer" -Y sign -n "$namespace-$tag" -f "$work/key.pub" "$work/payload"
mkdir "$work/upload"
cp "$work/src/$slug.zip" "$work/upload/$slug.zip"
mv "$work/payload.sig" "$work/upload/$slug.zip.sig"

# Check the signature as the plugin does, with the keys the tag trusts.
git show "$tag:includes/class-github-updater.php" > "$work/updater.php"
# shellcheck disable=SC2016 # the PHP code is meant for PHP, not for the shell
if ! php -r 'define( "ABSPATH", "/" ); require $argv[1]; exit( \CircleOne\Puhuri\GitHub_Updater::verify_signature( $argv[2], (string) file_get_contents( $argv[3] ), \CircleOne\Puhuri\GitHub_Updater::RELEASE_KEYS, $argv[4] ) ? 0 : 1 );' "$work/updater.php" "$work/upload/$slug.zip" "$work/upload/$slug.zip.sig" "$tag"; then
	echo "The plugin would refuse this signature: is your key in GitHub_Updater::RELEASE_KEYS?" >&2
	exit 1
fi

# The software bills of materials the workflow attached stay as they are.
gh release upload "$tag" "$work/upload/$slug.zip" "$work/upload/$slug.zip.sig" --repo "$repo" --clobber
gh release edit "$tag" --repo "$repo" --draft=false --latest
echo "Published $tag with its signature."
