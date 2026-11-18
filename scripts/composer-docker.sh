#!/usr/bin/env sh
# SPDX-FileCopyrightText: 2026 Interspace contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Run Composer (and the PHP tooling behind its scripts) in Docker, for machines
# without a local PHP installation. Example: scripts/composer-docker.sh qa
set -eu

repo_root=$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)

exec docker run --rm \
	--volume "${repo_root}:/app" \
	--volume interspace-composer-cache:/tmp/composer-cache \
	--env COMPOSER_CACHE_DIR=/tmp/composer-cache \
	--workdir /app \
	"${COMPOSER_IMAGE:-composer:2}" \
	composer "$@"
