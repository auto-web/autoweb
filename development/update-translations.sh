#!/bin/sh
# Updates the translations of the interface from the code (see DEVELOPMENT.md):
# - interface/locale/autoweb.pot: texts of the PHP files, of the Twig templates and of faq.ini (English);
# - each interface/locale/<language>/LC_MESSAGES/autoweb.po: new texts added (to translate), removed texts
#   commented out.
# With --check (CI), nothing is written: fails when interface/locale/autoweb.pot is not up to date, or when a .po
# misses a text of the code, or has an untranslated or fuzzy text.
# Needs PHP, the Composer dependencies (interface/vendor/) and gettext: e.g. in the dev machine,
#     development/incus.sh shell, then /opt/autoweb/development/update-translations.sh
set -eu

check=false
if [ "${1:-}" = "--check" ]; then
    check=true
fi

cd "$(dirname "$0")/../interface"
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT

# Twig templates and faq.ini, as PHP
php ../development/extract.php "$tmp"

find . -name '*.php' -not -path './vendor/*' -not -path './db/*' -not -path './locale/*' | sort > "$tmp/files"
find "$tmp" -name '*.php' | sort >> "$tmp/files"

pot=locale/autoweb.pot
if $check; then
    pot="$tmp/autoweb.pot"
fi
# No file locations, files read in a sorted order: the result only changes when the texts change
xgettext --from-code=UTF-8 --language=PHP --keyword=_ --keyword=gettext --keyword=ngettext:1,2 \
    --no-location --package-name=AutoWeb --output="$pot" --files-from="$tmp/files"

status=0
if $check; then
    # Same texts as the versioned template, whatever its creation date
    grep -v '^"POT-Creation-Date:' locale/autoweb.pot > "$tmp/versioned.pot" || true
    grep -v '^"POT-Creation-Date:' "$pot" > "$tmp/code.pot"
    if ! diff -u "$tmp/versioned.pot" "$tmp/code.pot" >&2; then
        echo "interface/locale/autoweb.pot: not up to date, run development/update-translations.sh" >&2
        status=1
    fi
fi
for po in locale/*/LC_MESSAGES/autoweb.po; do
    [ -e "$po" ] || continue
    if $check; then
        # Every text of the code translated in the .po, none fuzzy
        if ! msgcmp "$po" "$pot"; then
            status=1
        fi
        if [ -n "$(msgattrib --only-fuzzy --no-obsolete "$po")" ]; then
            echo "$po: fuzzy translations" >&2
            status=1
        fi
    else
        msgmerge --quiet --update --backup=off --no-location "$po" "$pot"
    fi
    echo "$po: $(msgfmt --check --statistics --output-file=/dev/null "$po" 2>&1)"
done
exit $status
