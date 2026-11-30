#!/bin/sh
set -eu

tsc --strict --noEmit .phpunit.cache/templates-types/two.d.ts tests/types/article.ts

if errors=$(tsc --strict --noEmit .phpunit.cache/templates-types/three.d.ts tests/types/article.ts 2>&1); then
    echo 'Expected the previous switch to reject the gallery variant.' >&2
    exit 1
fi
printf '%s\n' "$errors"
case "$errors" in
    *'
'*) exit 1 ;;
    'tests/types/article.ts('*'): error TS2322: '*'gallery'*"'never'." ) ;;
    *) exit 1 ;;
esac

tsc --strict --noEmit .phpunit.cache/templates-types/three.d.ts tests/types/article-with-gallery.ts
