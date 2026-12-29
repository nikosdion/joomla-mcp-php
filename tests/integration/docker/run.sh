#!/usr/bin/env bash
#
# Creates a throwaway Joomla site in Docker, runs the integration tests of the MCP server against it, and removes it.
#
# What it does, in order:
#   1. Remove whatever an earlier run left behind.
#   2. Get the requested Joomla version (from ../inbox/, or by downloading it) and install it.
#   3. Build Akeeba Ticket System from its working copy, if there is one, and install it. Do the same with Paddle
#      Integration, if E2E_PADDLE=1 in .env.
#   4. Provision an API token and the records our own tools cannot create.
#   5. Run PHPUnit, in a container with the same PHP version as the site.
#   6. Remove everything.
#
# Usage:  ./run.sh [options] [-- <extra PHPUnit arguments>]
#   -j, --joomla=VERSION   Joomla version, e.g. 6, 5.4 or 6.1.3
#   -p, --php=VERSION      PHP version of both the site and the MCP server, e.g. 8.1
#       --matrix           Run every Joomla and PHP pair of the shared matrix
#       --parallel=N       With --matrix on a remote host: run up to N pairs at the same time
#   -f, --filter=NAME      Passed to PHPUnit as --filter
#       --no-ats           Do not build or install Akeeba Ticket System; its tests are skipped
#       --skip-build       Install the newest packages already in the release folders instead of building them
#       --keep-containers  Leave the site running after the tests
#       --no-tests         Create the site, leave it running, and do not run the tests
#       --down             Remove a site which was left running
#       --host=HOST        Run everything on HOST over SSH, or "local"
#       --slot=N           On a remote host: which kept site to use or remove
#   -h, --help             Show this help
#
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SCRIPT_PATH="${SCRIPT_DIR}/$(basename "${BASH_SOURCE[0]}")"
INTEGRATION_DIR="$(cd "${SCRIPT_DIR}/.." && pwd)"
REPO_ROOT="$(cd "${INTEGRATION_DIR}/../.." && pwd)"
INBOX_DIR="${INTEGRATION_DIR}/inbox"
WWW_DIR="${SCRIPT_DIR}/www"
PROVISIONED="${INTEGRATION_DIR}/provisioned.json"
# find_repo <path>: the directory of another repository, given relative to the common projects root.
find_repo() {
	local dir="${REPO_ROOT}/../../$1"
	# A nested linked worktree: look next to the main repository.
	[ -d "${dir}" ] || dir="$(dirname "$(git -C "${REPO_ROOT}" rev-parse --path-format=absolute --git-common-dir 2>/dev/null)")/../../$1"
	echo "${dir}"
}
# Akeeba Ticket System
ATS_REPO="j5-akeeba/ats"
ATS_DIR="$(find_repo "${ATS_REPO}")"
# Paddle Integration, which only exists on Akeeba's own site.
PADDLE_REPO="j5-akeeba/paddle"
PADDLE_DIR="$(find_repo "${PADDLE_REPO}")"

cd "${SCRIPT_DIR}"

if [ -t 1 ]; then C_B='\033[0;34m'; C_G='\033[0;32m'; C_R='\033[0;31m'; C_Y='\033[0;33m'; C_0='\033[0m'; else C_B=; C_G=; C_R=; C_Y=; C_0=; fi
log()  { printf "${C_B}==>${C_0} %s\n" "$*"; }
ok()   { printf "${C_G}  ok${C_0} %s\n" "$*"; }
warn() { printf "${C_Y}  !!${C_0} %s\n" "$*"; }
die()  { printf "${C_R}ERROR:${C_0} %s\n" "$*" >&2; exit 1; }

# ---------------------------------------------------------------------------
# Options. Before anything is fetched or sent anywhere, so that a mistake is reported at once.
# ---------------------------------------------------------------------------
JOOMLA_OVERRIDE=""
PHP_OVERRIDE=""
WITH_ATS=1
SKIP_BUILD=0
ONLY_DOWN=0
RUN_TESTS=1
KEEP_CONTAINERS=0
RUN_MATRIX=0
PHPUNIT_ARGS=()
ORIGINAL_ARGS=("$@")

while [ $# -gt 0 ]; do
	case "$1" in
		-j|--joomla)       JOOMLA_OVERRIDE="$2"; shift 2;;
		--joomla=*)        JOOMLA_OVERRIDE="${1#*=}"; shift;;
		-p|--php)          PHP_OVERRIDE="$2"; shift 2;;
		--php=*)           PHP_OVERRIDE="${1#*=}"; shift;;
		--matrix)          RUN_MATRIX=1; shift;;
		-f|--filter)       PHPUNIT_ARGS+=("--filter" "$2"); shift 2;;
		--filter=*)        PHPUNIT_ARGS+=("--filter" "${1#*=}"); shift;;
		--no-ats)          WITH_ATS=0; shift;;
		--skip-build)      SKIP_BUILD=1; shift;;
		--down)            ONLY_DOWN=1; shift;;
		--no-tests)        RUN_TESTS=0; shift;;
		--keep-containers) KEEP_CONTAINERS=1; shift;;
		--host|--slot|--parallel) shift 2;;   # read by e2e_remote below
		--host=*|--slot=*|--parallel=*) shift;;
		-h|--help)         sed -n '2,/^#   -h, --help/p' "${SCRIPT_PATH}" | sed 's/^# \{0,1\}//'; exit 0;;
		--)                shift; while [ $# -gt 0 ]; do PHPUNIT_ARGS+=("$1"); shift; done;;
		*)                 die "Unknown option: $1 (use --help)";;
	esac
done

set -- ${ORIGINAL_ARGS[@]+"${ORIGINAL_ARGS[@]}"}

if [ "${WITH_ATS}" -eq 1 ] && [ ! -f "${ATS_DIR}/build.xml" ]; then
	warn "There is no ${ATS_REPO} working copy: the Akeeba Ticket System tests will be skipped."
	WITH_ATS=0
fi

# Read before the run goes to a remote host, because that needs the working copy.
WITH_PADDLE=0
if [ -f .env ] && grep -qE '^E2E_PADDLE=1[[:space:]]*$' .env; then WITH_PADDLE=1; fi
if [ "${WITH_PADDLE}" -eq 1 ] && [ ! -f "${PADDLE_DIR}/build.xml" ]; then
	die "E2E_PADDLE=1 in .env, but there is no ${PADDLE_REPO} working copy."
fi

# ---------------------------------------------------------------------------
# This machine, or a remote host? In the second case e2e_remote runs all of this there, and exits with its status. See
# "Remote E2E hosts" in ../buildfiles/README.md.
# ---------------------------------------------------------------------------
E2E_REMOTE_SH="${REPO_ROOT}/../buildfiles/docker/e2e/remote.sh"
# A nested linked worktree has no ../buildfiles of its own: use the one next to the main repository.
[ -f "${E2E_REMOTE_SH}" ] || E2E_REMOTE_SH="$(dirname "$(git -C "${REPO_ROOT}" rev-parse --path-format=absolute --git-common-dir)")/../buildfiles/docker/e2e/remote.sh"
[ -f "${E2E_REMOTE_SH}" ] || die "The integration tests need the akeeba/buildfiles repository, checked out as 'buildfiles' next to this one."
. "${E2E_REMOTE_SH}"
E2E_LIB="$(cd "$(dirname "${E2E_REMOTE_SH}")" && pwd)"

E2E_HARNESS_DIR="${SCRIPT_DIR}"
E2E_CONFIG_FILE="${SCRIPT_DIR}/.env"
E2E_PORTS=(HTTP_PORT)
E2E_SIBLINGS=()
E2E_INCLUDE=()
if [ "${WITH_ATS}" -eq 1 ]; then
	E2E_SIBLINGS+=("${ATS_REPO}")
	E2E_INCLUDE+=("${ATS_REPO}:component/backend/vendor")
fi
[ "${WITH_PADDLE}" -eq 0 ] || E2E_SIBLINGS+=("${PADDLE_REPO}")
# Only there after a failed or kept run.
E2E_RESULTS=(tests/integration/docker/www/php-errors.log)
E2E_VERSION_FLAGS=("--joomla|-j=" "--php|-p=" "--matrix" "--no-ats")
E2E_REQUIRE=(composer)

[ -f "${E2E_LIB}/matrix" ] || die "${E2E_LIB}/matrix not found. Update the akeeba/buildfiles checkout next to this repository."
# In a subshell: the variables of the matrix must not leak into this run yet.
E2E_MATRIX_ARGS=()
while IFS= read -r entry; do
	[ -z "${entry}" ] || E2E_MATRIX_ARGS+=("${entry}")
done < <( . "${E2E_LIB}/matrix"; for entry in ${JOOMLA_MATRIX}; do echo "--joomla=${entry%%:*} --php=${entry#*:}"; done )

e2e_remote "${BASH_SOURCE[0]}" "$@"

# ---------------------------------------------------------------------------
# Test run records. See "Test run records" in ../buildfiles/README.md.
# ---------------------------------------------------------------------------
RECORD_SH="${E2E_LIB}/../../testing/record.sh"
# shellcheck source=/dev/null
[ ! -f "${RECORD_SH}" ] || . "${RECORD_SH}"
if ! type record_abort >/dev/null 2>&1; then
	warn "This run will NOT be recorded. Update the akeeba/buildfiles checkout next to this repository."
	RECORD_JUNIT=/dev/null
	record_begin() { :; }
	record_args() { :; }
	record_plan() { :; }
	record_suite() { :; }
	record_end() { :; }
	record_abort() { :; }
fi
record_begin "${REPO_ROOT}"
record_args "$@"

# ---------------------------------------------------------------------------
# Settings
# ---------------------------------------------------------------------------
command -v docker >/dev/null 2>&1 || die "Docker is not installed or not on PATH."
docker compose version >/dev/null 2>&1 || die "The Docker Compose plugin is not installed."
DC() { docker compose -f "${SCRIPT_DIR}/docker-compose.yml" "$@"; }

if [ ! -f .env ]; then
	cp env.dist .env
	log "Created .env from env.dist"
fi

# The versions come after .env, so that an old .env cannot change what is tested.
set -a
. ./.env
. "${E2E_LIB}/matrix"
set +a
e2e_apply_overrides
[ -z "${JOOMLA_OVERRIDE}" ] || export JOOMLA_VERSION="${JOOMLA_OVERRIDE}"
[ -z "${PHP_OVERRIDE}" ] || export PHP_VERSION="${PHP_OVERRIDE}"

php_cli()   { DC exec -T php php "$@"; }
mysql_cli() { DC exec -T db mysql -uroot -p"${DB_ROOT_PASSWORD}" "$@"; }

# ---------------------------------------------------------------------------
# Matrix: run this script again for each pair.
# ---------------------------------------------------------------------------
if [ "${RUN_MATRIX}" -eq 1 ]; then
	# Where to run has been decided. A child must not choose again.
	export E2E_DOCKER_HOST=local
	FAILED=""
	EXTRA=("--host=local")
	[ "${WITH_ATS}" -eq 1 ] || EXTRA+=("--no-ats")
	[ "${SKIP_BUILD}" -eq 0 ] || EXTRA+=("--skip-build")
	for entry in ${JOOMLA_MATRIX}; do
		echo
		log "──────── Joomla ${entry%%:*} on PHP ${entry#*:} ────────"
		"${SCRIPT_PATH}" --joomla="${entry%%:*}" --php="${entry#*:}" "${EXTRA[@]}" -- ${PHPUNIT_ARGS[@]+"${PHPUNIT_ARGS[@]}"} \
			|| FAILED="${FAILED} ${entry}"
		# The extensions are the same for every pair: build them once.
		EXTRA+=("--skip-build")
	done
	echo
	[ -z "${FAILED}" ] || die "The matrix FAILED on:${FAILED}"
	ok "The matrix passed on: ${JOOMLA_MATRIX}"
	exit 0
fi

# ---------------------------------------------------------------------------
# Cleaning up
# ---------------------------------------------------------------------------
remove_www() {
	[ -d "${WWW_DIR}" ] || return 0
	# Some files may belong to the container's user.
	rm -rf "${WWW_DIR:?}" 2>/dev/null || docker run --rm -v "${SCRIPT_DIR}:/work" alpine:3 rm -rf /work/www || true
}

scrub() {
	log "Removing whatever an earlier run left behind"
	DC down --volumes --remove-orphans >/dev/null 2>&1 || true
	remove_www
	rm -f "${PROVISIONED}"
	mkdir -p "${WWW_DIR}"
}

STACK_DOWN=0
teardown() {
	log "Removing the site"
	DC down --volumes --remove-orphans >/dev/null 2>&1 || true
	rm -f "${PROVISIONED}"
	STACK_DOWN=1
}

if [ "${ONLY_DOWN}" -eq 1 ]; then
	scrub
	remove_www
	ok "Everything is removed."
	exit 0
fi

# However this ends (the tests finish, a command fails, Ctrl-C, a kill), nothing is left running, unless asked to.
FINISHED=0
finish() {
	FINISHED=1
	exit "$1"
}

on_exit() {
	local status=$?

	trap - EXIT INT TERM

	# After a fatal shell error, macOS' Bash 3.2 gets here with status 0. Only finish() means success.
	[ "${status}" -ne 0 ] || [ "${FINISHED}" -eq 1 ] || status=1

	record_abort

	if [ "${KEEP_CONTAINERS}" -eq 1 ] || [ "${RUN_TESTS}" -eq 0 ]; then
		exit "${status}"
	fi

	[ "${STACK_DOWN}" -eq 1 ] || teardown

	if [ "${status}" -eq 0 ]; then
		remove_www
	else
		warn "Left the site's files for inspection: ${WWW_DIR}"
	fi

	exit "${status}"
}
trap on_exit EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

# ---------------------------------------------------------------------------
# Creating the site
# ---------------------------------------------------------------------------
version_lt() {
	[ "$1" != "$2" ] && [ "$(printf '%s\n%s\n' "$1" "$2" | sort -V | head -1)" = "$1" ]
}

acquire_joomla() {
	log "Getting Joomla ${JOOMLA_VERSION}"
	command -v unzip >/dev/null 2>&1 || die "unzip is not installed."
	[ -f "${E2E_LIB}/joomla/acquire.sh" ] || die "Update the akeeba/buildfiles checkout next to this repository."
	# shellcheck source=/dev/null
	. "${E2E_LIB}/joomla/acquire.sh"
	joomla_acquire "${JOOMLA_VERSION}" "${INBOX_DIR}"
	unzip -q -o "${JOOMLA_ZIP}" -d "${WWW_DIR}"

	local minimum
	minimum="$(sed -nE "s/.*define\\('JOOMLA_MINIMUM_PHP',[[:space:]]*'([0-9.]+)'\\).*/\1/p" "${WWW_DIR}/index.php" | head -1)"
	if [ -n "${minimum}" ] && version_lt "${PHP_VERSION}.99" "${minimum}"; then
		warn "Joomla ${JOOMLA_RESOLVED} needs PHP ${minimum}, but this run asked for PHP ${PHP_VERSION}."
		# 77 tells a parallel matrix to count this pair as skipped.
		if [ "${E2E_MATRIX_ENTRY:-0}" = "1" ]; then finish 77; fi
		finish 1
	fi
	ok "Joomla ${JOOMLA_RESOLVED}"
}

start_services() {
	log "Starting the services (PHP ${PHP_VERSION}, Apache ${APACHE_VERSION}, MySQL ${MYSQL_VERSION})"
	"${E2E_LIB}/images.sh" ensure php "${PHP_VERSION}"
	"${E2E_LIB}/images.sh" ensure web "${APACHE_VERSION}"
	DC up -d

	local tries=0
	until mysql_cli -e "SELECT 1;" >/dev/null 2>&1; do
		tries=$((tries + 1))
		[ "${tries}" -le 60 ] || die "MySQL did not start in time."
		sleep 1
	done
	tries=0
	until curl -fsS -o /dev/null "http://localhost:${HTTP_PORT}/index.php" 2>/dev/null; do
		tries=$((tries + 1))
		[ "${tries}" -le 60 ] || die "Apache did not start in time on port ${HTTP_PORT}."
		sleep 1
	done
	ok "The services are up"
}

# set_config <name> <PHP literal>: changes, or adds, a setting in Joomla's configuration.php.
set_config() {
	local file="${WWW_DIR}/configuration.php"

	if grep -qE "public[[:space:]]+\\\$$1[[:space:]]*=" "${file}"; then
		awk -v key="$1" -v val="$2" '$0 ~ ("public[ \t]+\\$" key "[ \t]*=") { print "\tpublic $" key " = " val ";"; next } { print }' \
			"${file}" > "${file}.tmp"
	else
		awk -v key="$1" -v val="$2" '{ print } /class[[:space:]]+JConfig/ && !done { print "\tpublic $" key " = " val ";"; done = 1 }' \
			"${file}" > "${file}.tmp"
	fi
	mv "${file}.tmp" "${file}"
}

install_joomla() {
	log "Installing Joomla"
	php_cli installation/joomla.php install \
		--site-name "${SITE_NAME}" \
		--admin-user "${ADMIN_NAME}" --admin-username "${ADMIN_USERNAME}" \
		--admin-password "${ADMIN_PASSWORD}" --admin-email "${ADMIN_EMAIL}" \
		--db-type mysqli --db-host db --db-user "${DB_USER}" --db-pass "${DB_PASSWORD}" --db-name "${DB_NAME}" \
		--db-prefix "${DB_PREFIX}" --db-encryption 0 --public-folder "" \
		|| die "Joomla could not be installed."
	# Joomla does not run while this folder exists.
	rm -rf "${WWW_DIR:?}/installation"

	set_config mailonline "false"
	set_config debug "false"
	set_config caching "0"
	set_config offset "'UTC'"
	# Leaves error reporting to config/php.ini.
	set_config error_reporting "'default'"
	ok "Joomla is installed"
}

# install_extension <name> <working copy> <package file name pattern> <component>
install_extension() {
	local package

	if [ "${SKIP_BUILD}" -eq 0 ]; then
		command -v phing >/dev/null 2>&1 || die "phing is needed to build $1. Use --skip-build to install a package which is already built."
		log "Building $1 from its working copy"
		( cd "$2" && phing git ) > "${SCRIPT_DIR}/www/$4-build.log" 2>&1 \
			|| { tail -40 "${SCRIPT_DIR}/www/$4-build.log"; die "$1 could not be built."; }
	fi

	# The pattern is not quoted, so that it is expanded.
	package="$(ls -t "$2"/release/$3 2>/dev/null | head -1 || true)"
	[ -n "${package}" ] || die "There is no $3 in $2/release."
	log "Installing $(basename "${package}")"
	cp "${package}" "${WWW_DIR}/extension.zip"
	php_cli cli/joomla.php extension:install --path=/var/www/html/extension.zip || die "$1 could not be installed."
	rm -f "${WWW_DIR}/extension.zip"
	# The installer can refuse a package, and still report success.
	[ -n "$(mysql_cli -N "${DB_NAME}" -e "SELECT extension_id FROM ${DB_PREFIX}extensions WHERE element = '$4' AND type = 'component'" 2>/dev/null)" ] \
		|| die "Joomla reported success, but $1 is not installed."
	ok "$1 is installed"
}

provision() {
	log "Provisioning the API token and the test records"
	cp "${INTEGRATION_DIR}/provision.php" "${WWW_DIR}/e2e-provision.php"
	( umask 077; php_cli e2e-provision.php > "${PROVISIONED}" ) || die "Provisioning failed."
	rm -f "${WWW_DIR}/e2e-provision.php"
	ok "Provisioned"
}

run_tests() {
	local status=0 php mysql

	php="$(php_cli -r 'echo PHP_VERSION;' </dev/null 2>/dev/null)" || php="${PHP_VERSION}"
	mysql="$(mysql_cli -N -e 'SELECT VERSION();' </dev/null 2>/dev/null)" || mysql="${MYSQL_VERSION}"
	RECORD_FACTS=("php=${php}" "joomla=${JOOMLA_RESOLVED}" "database=MySQL ${mysql}")

	log "Running the integration tests on Joomla ${JOOMLA_RESOLVED} and PHP ${php}"
	record_suite integration
	DC exec -T client php vendor/bin/phpunit -c phpunit-integration.xml --log-junit /tmp/junit.xml \
		${PHPUNIT_ARGS[@]+"${PHPUNIT_ARGS[@]}"} || status=$?
	DC exec -T client cat /tmp/junit.xml > "${RECORD_JUNIT}" 2>/dev/null || status=1

	# PHPUnit is happy when every test was skipped. We are not.
	if [ "${status}" -eq 0 ] && ! DC exec -T client php -r '
		$suite = simplexml_load_file("/tmp/junit.xml")->testsuite;
		exit((int) $suite["tests"] - (int) $suite["skipped"] > 0 ? 0 : 1);'; then
		warn "No test ran. That is not a pass."
		status=1
	fi
	record_end "${status}"

	return "${status}"
}

# ---------------------------------------------------------------------------
# Main
# ---------------------------------------------------------------------------
[ "${RUN_TESTS}" -eq 0 ] || record_plan integration
scrub
if [ "${RUN_TESTS}" -eq 1 ]; then
	command -v composer >/dev/null 2>&1 || die "composer is not on PATH."
	( cd "${REPO_ROOT}" && composer install --no-interaction --no-progress --quiet ) || die "composer install failed."
fi
acquire_joomla
start_services
install_joomla
if [ "${WITH_ATS}" -eq 1 ]; then install_extension "Akeeba Ticket System" "${ATS_DIR}" 'pkg_ats-*-pro.zip' com_ats; fi
if [ "${WITH_PADDLE}" -eq 1 ]; then install_extension "Paddle Integration" "${PADDLE_DIR}" 'pkg_paddle-*.zip' com_paddle; fi
provision

TEST_STATUS=0
[ "${RUN_TESTS}" -eq 0 ] || run_tests || TEST_STATUS=$?

if [ "${TEST_STATUS}" -ne 0 ] && [ -s "${WWW_DIR}/php-errors.log" ]; then
	warn "The end of the site's PHP error log:"
	tail -40 "${WWW_DIR}/php-errors.log"
fi

if [ "${KEEP_CONTAINERS}" -eq 1 ] || [ "${RUN_TESTS}" -eq 0 ]; then
	ok "The site is still running:"
	echo "     http://localhost:${HTTP_PORT}/administrator  (${ADMIN_USERNAME} / ${ADMIN_PASSWORD})"
	echo "     docker compose -f ${SCRIPT_DIR}/docker-compose.yml exec client php vendor/bin/phpunit -c phpunit-integration.xml --filter SomeTest"
	echo "     ${SCRIPT_DIR}/run.sh --down   # to remove it"
fi

finish "${TEST_STATUS}"
