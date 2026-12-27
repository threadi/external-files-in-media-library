#!/usr/bin/env bash
#
# Runs all PHPUnit tests in two parts at the same time, which needs about half of the time of "composer test".
#
# Usage:
#   bin/run-tests-parallel.sh [log file]
#
# Each part has its own WordPress files, database, temporary directory and test servers, so they do not influence each
# other. The databases are created in an own temporary MariaDB server (in the memory, if possible). The database of the
# usual tests is not used. Everything is removed at the end.
#
# Needs the WordPress for the tests ("composer test-install") and the program "mariadbd" (or "mysqld" of MariaDB). Without
# this program, or as root, the tests run one after the other like with "composer test".
#
# The files need up to 1 GB for a short time. If the temporary directory has less space, /var/tmp or the memory is used.
# Set EFML_TEST_PARALLEL_DIR to use another directory.

set -euo pipefail

cd "$(dirname "$0")/.."
PLUGIN_DIR="$(pwd)"
LOG_FILE="${1:-}"
TMP="${TMPDIR:-/tmp}"
TMP="${TMP%/}"
CORE_DIR="${WP_CORE_DIR:-$TMP/wordpress}"
LIB_DIR="${WP_TESTS_DIR:-$TMP/wordpress-tests-lib}"
PHP_BIN="${PHP_BINARY:-php}"
PORT="${EFML_TEST_PARALLEL_PORT:-23400}"
GUARD=""
WORK_DIR=""
DB_DIR=""

# return the free space of a directory in MB.
free_space() {
  df -Pm "$1" 2> /dev/null | awk 'NR==2 {print $4}'
}

error() {
  echo "Error: $1" >&2
  exit 1
}

# stop everything this script has started and remove its files.
cleanup() {
  # a second signal (Ant sends one in addition to Ctrl+C) must not stop the cleanup.
  trap '' INT TERM HUP PIPE
  trap - EXIT
  [ -z "$GUARD" ] || kill -9 "$GUARD" 2> /dev/null || true
  for PART in 1 2; do
    if [ -n "$WORK_DIR" ] && [ -f "$WORK_DIR/$PART/phpunit.pid" ]; then
      kill "$(cat "$WORK_DIR/$PART/phpunit.pid")" 2> /dev/null || true
    fi
  done
  if [ -n "$WORK_DIR" ]; then
    for PART in 1 2; do
      EFML_TEST_SERVERS_DIR="$WORK_DIR/$PART/servers" bash bin/test-servers.sh stop > /dev/null 2>&1 || true
    done
  fi
  if [ -n "$DB_DIR" ] && [ -f "$DB_DIR/db.pid" ]; then
    PID="$(cat "$DB_DIR/db.pid")"
    kill "$PID" 2> /dev/null || true
    for _ in $(seq 1 100); do
      kill -0 "$PID" 2> /dev/null || break
      sleep 0.1
    done
  fi
  [ -z "$DB_DIR" ] || rm -rf "$DB_DIR"
  [ -z "$WORK_DIR" ] || rm -rf "$WORK_DIR"
}

# run the tests one after the other.
run_serial() {
  echo "Note: $1 The tests run one after the other."
  local RESULT=0
  bash bin/test-servers.sh start || true
  if [ -n "$LOG_FILE" ]; then
    "$PHP_BIN" vendor/bin/phpunit > "$LOG_FILE" 2>&1 || RESULT=$?
    tail -n 5 "$LOG_FILE"
  else
    "$PHP_BIN" vendor/bin/phpunit || RESULT=$?
  fi
  bash bin/test-servers.sh stop || true
  exit "$RESULT"
}

[ -f "$CORE_DIR/wp-settings.php" ] && [ -f "$LIB_DIR/wp-tests-config.php" ] || error "The WordPress for the tests is missing - run \"composer test-install\" before."

# search the programs of MariaDB.
PATH="$PATH:/usr/sbin:/usr/local/sbin"
DB_SERVER="$(command -v mariadbd || command -v mysqld || true)"
DB_INSTALL="$(command -v mariadb-install-db || true)"
DB_CLIENT="$(command -v mariadb || command -v mysql || true)"
[ "$(id -u)" != "0" ] || run_serial "This script does not start servers as root."
[ -n "$DB_SERVER" ] && [ -n "$DB_INSTALL" ] && [ -n "$DB_CLIENT" ] || run_serial "The program \"mariadbd\" is missing."

trap cleanup EXIT
trap 'exit 130' INT TERM HUP

# use the first directory with enough space: without space the test servers do not answer anymore and each test for them
# waits until its timeout.
WORK_BASE=""
for DIR in ${EFML_TEST_PARALLEL_DIR:+"$EFML_TEST_PARALLEL_DIR"} "$TMP" /var/tmp /dev/shm; do
  if [ -d "$DIR" ] && [ -w "$DIR" ] && [ "$(free_space "$DIR")" -ge 1024 ]; then
    WORK_BASE="$DIR"
    break
  fi
done
[ -n "$WORK_BASE" ] || error "The tests need 1 GB of free space in $TMP or /var/tmp."
WORK_DIR="$(mktemp -d "$WORK_BASE/efml-tests-XXXXXX")"
echo "Files of the tests: $WORK_DIR ($(free_space "$WORK_BASE") MB free)"

# start the database in the memory, if at least 1 GB is available there.
DB_BASE="$WORK_DIR"
if [ -w /dev/shm ] && [ "$(free_space /dev/shm)" -ge 1024 ]; then
  DB_BASE="/dev/shm"
fi
DB_DIR="$(mktemp -d "$DB_BASE/efml-tests-db-XXXXXX")"
mkdir "$WORK_DIR/db-tmp"
"$DB_INSTALL" --no-defaults --datadir="$DB_DIR" --tmpdir="$WORK_DIR/db-tmp" --auth-root-authentication-method=normal --skip-test-db > "$WORK_DIR/db.log" 2>&1 || { cat "$WORK_DIR/db.log"; error "The database could not be created."; }
# the data are only temporary, so they must not be written to the disk immediately.
"$DB_SERVER" --no-defaults --datadir="$DB_DIR" --socket="$DB_DIR/s.sock" --tmpdir="$WORK_DIR/db-tmp" --skip-networking --pid-file="$DB_DIR/db.pid" --innodb-flush-log-at-trx-commit=0 --innodb-log-file-size=32M >> "$WORK_DIR/db.log" 2>&1 &
SQL="CREATE DATABASE efml_part_1; CREATE DATABASE efml_part_2; CREATE USER tester@localhost IDENTIFIED BY 'tester'; GRANT ALL ON \`efml\_part\_%\`.* TO tester@localhost;"
for TRY in $(seq 1 60); do
  if "$DB_CLIENT" --no-defaults --socket="$DB_DIR/s.sock" --user=root -e "$SQL" 2> /dev/null; then
    break
  fi
  [ "$TRY" -lt 60 ] || { cat "$WORK_DIR/db.log"; error "The database could not be started."; }
  sleep 0.5
done

# copy a file or directory with hard links, if possible.
copy_files() {
  cp -al "$1" "$2" 2> /dev/null || { rm -rf "$2"; cp -a "$1" "$2"; }
}

# prepare both parts.
for PART in 1 2; do
  DIR="$WORK_DIR/$PART"
  mkdir -p "$DIR/tmp"

  # use hard links to save time and space, if the directory is on the same file system. The uploads of former tests are
  # not used.
  mkdir "$DIR/wordpress"
  for FILE in "$CORE_DIR"/* "$CORE_DIR"/wp-content/*; do
    case "$FILE" in
      "$CORE_DIR/wp-content") mkdir "$DIR/wordpress/wp-content" ;;
      "$CORE_DIR/wp-content/uploads") ;;
      *) copy_files "$FILE" "$DIR/wordpress${FILE#"$CORE_DIR"}" ;;
    esac
  done
  mkdir "$DIR/wordpress/wp-content/uploads"
  copy_files "$LIB_DIR" "$DIR/lib"
  rm -f "$DIR/lib/wp-tests-config.php"
done

# create the configurations for WordPress and PHPUnit and assign each file with tests to exactly one part.
"$PHP_BIN" -r '
list( , $plugin, $work, $lib, $socket ) = $argv;
$last  = "tests/Unit/Scenarios/Uninstall.php";
$parts = array( 1 => array(), 2 => array() );
$files = array();
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $plugin . "/tests/Unit", FilesystemIterator::SKIP_DOTS ) ) as $file ) {
	if ( "php" === $file->getExtension() ) {
		$files[] = substr( $file->getPathname(), strlen( $plugin ) + 1 );
	}
}
sort( $files );
foreach ( $files as $file ) {
	// both parts need about the same time with this assignment.
	if ( $file !== $last ) {
		$parts[ preg_match( "#^tests/Unit/ExternalFiles/[^PRSUVW/][^/]*$#", $file ) ? 1 : 2 ][] = $file;
	}
}
// the uninstallation must be the last test, see phpunit.xml.dist.
$parts[2][] = $last;
foreach ( $parts as $part => $list ) {
	$suite = "";
	foreach ( $list as $file ) {
		$suite .= "<file>" . htmlspecialchars( $plugin . "/" . $file, ENT_XML1 ) . "</file>";
	}
	$xml = file_get_contents( $plugin . "/phpunit.xml.dist" );
	$xml = preg_replace_callback( "#<testsuites>.*</testsuites>#s", static fn() => "<testsuites><testsuite name=\"part-" . $part . "\">" . $suite . "</testsuite></testsuites>", $xml, 1, $count_suites );
	$xml = str_replace( "bootstrap=\"tests/", "bootstrap=\"" . htmlspecialchars( $plugin, ENT_XML1 | ENT_COMPAT ) . "/tests/", $xml, $count_bootstrap );
	$xml = preg_replace( "#<coverage>.*</coverage>#s", "", $xml );
	if ( 1 !== $count_suites || 1 !== $count_bootstrap ) {
		fwrite( STDERR, "phpunit.xml.dist has an unknown structure.\n" );
		exit( 1 );
	}
	file_put_contents( $work . "/" . $part . "/phpunit.xml", $xml );

	$values = array( "ABSPATH" => $work . "/" . $part . "/wordpress/", "DB_NAME" => "efml_part_" . $part, "DB_USER" => "tester", "DB_PASSWORD" => "tester", "DB_HOST" => "localhost:" . $socket );
	$config = file_get_contents( $lib . "/wp-tests-config.php" );
	foreach ( $values as $name => $value ) {
		$config = preg_replace_callback( "#^(\s*)define\(\s*[\x27\"]" . $name . "[\x27\"]\s*,.*\);#m", static fn( $match ) => $match[1] . "define( \x27" . $name . "\x27, " . var_export( $value, true ) . " );", $config, -1, $count );
		if ( 1 !== $count ) {
			fwrite( STDERR, "wp-tests-config.php does not define " . $name . " exactly once.\n" );
			exit( 1 );
		}
	}
	file_put_contents( $work . "/" . $part . "/lib/wp-tests-config.php", $config );
}
echo count( $files ) . " files with tests: " . count( $parts[1] ) . " in part 1, " . count( $parts[2] ) . " in part 2\n";
' "$PLUGIN_DIR" "$WORK_DIR" "$LIB_DIR" "$DB_DIR/s.sock"

# search free ports for the test servers of both parts, e.g. if the tests are already running for another copy.
PORT="$("$PHP_BIN" -r '
for ( $port = (int) $argv[1]; $port < $argv[1] + 8000; $port += 400 ) {
	foreach ( array( 200, 400 ) as $part ) {
		foreach ( array( 1, 2, 3, 4, 5, 6, 50, 51, 52 ) as $number ) {
			$socket = @stream_socket_server( "tcp://127.0.0.1:" . ( $port + $part + $number ) );
			if ( ! $socket ) {
				continue 3;
			}
			fclose( $socket );
		}
	}
	echo $port;
	exit( 0 );
}
exit( 1 );
' "$PORT")" || error "No free ports found for the test servers, set EFML_TEST_PARALLEL_PORT."

# run one part.
run_part() {
  local DIR="$WORK_DIR/$1"
  local BASE=$((PORT + $1 * 200))
  export TMPDIR="$DIR/tmp" WP_CORE_DIR="$DIR/wordpress" WP_TESTS_DIR="$DIR/lib" EFML_TEST_SERVERS_DIR="$DIR/servers"
  export EFML_TEST_FTP_PORT=$((BASE + 1)) EFML_TEST_FTP_NAT_PORT=$((BASE + 2)) EFML_TEST_FTPS_PORT=$((BASE + 3)) EFML_TEST_FTPS_NOREUSE_PORT=$((BASE + 4))
  export EFML_TEST_SFTP_PORT=$((BASE + 5)) EFML_TEST_HTTP_PORT=$((BASE + 6)) EFML_TEST_FTP_PASSIVE_PORTS_START=$((BASE + 50))
  echo "$BASHPID" > "$DIR/phpunit.pid"
  bash bin/test-servers.sh start > "$DIR/servers.log" 2>&1 || true
  # do not skip many tests silently.
  if grep -q "already in use" "$DIR/servers.log"; then
    echo "The test servers could not be started, as their ports are used by another program."
    exit 1
  fi
  exec "$PHP_BIN" vendor/bin/phpunit -c "$DIR/phpunit.xml" --do-not-cache-result
}

# clean up, if this script has been killed without the possibility to do it by itself.
guard() {
  trap '' INT TERM HUP
  GUARD=""
  while kill -0 "$$" 2> /dev/null; do
    sleep 1
  done
  cleanup
}

# return the progress of a part.
progress() {
  grep -aoE '[0-9]+ / [0-9]+ \( *[0-9]+%\)' "$WORK_DIR/$1/phpunit.log" 2> /dev/null | tail -n 1 || true
}

(guard) > /dev/null 2>&1 < /dev/null &
GUARD=$!
disown "$GUARD"
START=$SECONDS
(run_part 1) > "$WORK_DIR/1/phpunit.log" 2>&1 &
PID_1=$!
(run_part 2) > "$WORK_DIR/2/phpunit.log" 2>&1 &
PID_2=$!

# show the progress every 20 seconds.
NEXT=20
while kill -0 "$PID_1" 2> /dev/null || kill -0 "$PID_2" 2> /dev/null; do
  sleep 1
  if [ $((SECONDS - START)) -ge "$NEXT" ]; then
    NEXT=$((NEXT + 20))
    # stop immediately without free space: the results would be wrong and the tests would need very long.
    for DIR in "$WORK_DIR" "$DB_DIR"; do
      [ "$(free_space "$DIR")" -ge 50 ] || error "No free space left in $DIR. The tests have been stopped."
    done
    echo "$((SECONDS - START)) s - part 1: $(progress 1) - part 2: $(progress 2)"
  fi
done
RESULT_1=0
RESULT_2=0
wait "$PID_1" || RESULT_1=$?
wait "$PID_2" || RESULT_2=$?

# show the results.
[ -z "$LOG_FILE" ] || cat "$WORK_DIR/1/phpunit.log" "$WORK_DIR/2/phpunit.log" > "$LOG_FILE"
for PART in 1 2; do
  RESULT="RESULT_$PART"
  echo "--- Part $PART (exit code ${!RESULT}) ---"
  cat "$WORK_DIR/$PART/servers.log"
  if [ "${!RESULT}" = "0" ]; then
    tail -n 6 "$WORK_DIR/$PART/phpunit.log"
  else
    cat "$WORK_DIR/$PART/phpunit.log"
  fi
done
echo "All tests needed $((SECONDS - START)) seconds."
[ "$RESULT_1" = "0" ] && [ "$RESULT_2" = "0" ]
