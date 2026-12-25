#!/bin/bash
# The APK is 106MB, over GitHub's 100MB file limit, so the server keeps its own copy.
# A later deploy leaves that copy in place.
set -u
cd /var/www/carmaxing
mkdir -p public/downloads
target="public/downloads/carmaxing.apk"
if [ -s "$target" ]; then
    echo "android-apk: already present"
    exit 0
fi
url="https://expo.dev/artifacts/eas/_GbaqCBVSiHJRSfa9Sdffjqi1XwrjYFu-K8aNNpjQc8.apk"
if curl -fL --retry 3 --retry-delay 2 -o "${target}.partial" "$url"; then
    mv "${target}.partial" "$target"
    chmod 644 "$target"
    echo "android-apk: saved"
else
    rm -f "${target}.partial"
    echo "android-apk: download failed. /android will 404."
fi
exit 0
