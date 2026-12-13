#!/bin/sh
# Builds sofia-sip, spandsp and FreeSWITCH from verified release commits
# into $PREFIX. Used by the Dockerfile; runnable on a Debian/Ubuntu host
# with the build dependencies installed.
# Usage: build.sh <source-dir> <prefix> <modules.conf>
set -eu

src=$1
prefix=$2
modules=$3
jobs=$(nproc)

fetch() { # repo tag commit dir
	git clone --quiet --depth 1 --branch "$2" "https://github.com/$1.git" "$src/$4"
	actual=$(git -C "$src/$4" rev-parse HEAD)
	[ "$actual" = "$3" ] || { echo "$4: expected $3, got $actual" >&2; exit 1; }
}

mkdir -p "$src"
fetch freeswitch/sofia-sip "$SOFIA_SIP_VERSION" "$SOFIA_SIP_COMMIT" sofia-sip
fetch freeswitch/spandsp "$SPANDSP_VERSION" "$SPANDSP_COMMIT" spandsp
fetch signalwire/freeswitch "$FREESWITCH_VERSION" "$FREESWITCH_COMMIT" freeswitch

export PKG_CONFIG_PATH="$prefix/lib/pkgconfig"
export LD_LIBRARY_PATH="$prefix/lib"

(cd "$src/sofia-sip" && ./bootstrap.sh && ./configure --prefix="$prefix" --with-pic --without-doxygen \
	&& make -j"$jobs" && make install)
(cd "$src/spandsp" && ./bootstrap.sh && ./configure --prefix="$prefix" --with-pic \
	&& make -j"$jobs" && make install)
# Upstream's default optimisation level (-O2), as distribution packages
# build it. --enable-optimization adds -O3 and more, under which GCC 14
# (Debian trixie) reports out-of-bounds false positives that FreeSWITCH's
# -Werror turns into build failures.
(cd "$src/freeswitch" && cp "$modules" modules.conf && ./bootstrap.sh -j \
	&& ./configure --prefix="$prefix" --disable-libvpx --disable-libyuv \
		LDFLAGS="-Wl,-rpath,$prefix/lib" \
	&& make -j"$jobs" && make install)

# Sample configuration, sounds and headers are not part of the runtime.
rm -rf "$prefix/conf" "$prefix/include" "$prefix/share/freeswitch/sounds"
find "$prefix" -name '*.la' -delete
find "$prefix" -name '*.a' -delete
