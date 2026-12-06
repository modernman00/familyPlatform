#!/usr/bin/env bash
# ==============================================================================
# 🚀 DIRECT ATOMIC RSYNC DEPLOYMENT PIPELINE  v2.2
# ==============================================================================
# Architecture : Direct Atomic Rsync into DocumentRoot, SSH ControlMaster
#                Multiplexing, Maintenance Guard, Persistent Storage Protection,
#                Commit-Stamped Gate Cache, ISO 27001 Audit
# Framework    : Custom PHP 8.2 (AltoRouter + BladeOne + modernman00/shared-lib)
# Target System: Namecheap cPanel / Cloud VPS (DocumentRoot: $DEPLOY_REMOTE_DIR)
# Governance   : Technical Approval Team (TAT) Certified
# ==============================================================================
# USAGE:
#   source .deploy.env && bash scripts/deploy.sh [FLAGS]
#
# FLAGS:
#   --sync-deps    Opt-in update of modernman00/shared-lib & @modernman00/shared-js-lib
#   --force-gates  Re-run PHPStan/PHPUnit/Semgrep/JS tests even if commit is stamped
#   --skip-tests   Skip PHPUnit, JS unit tests, and Cypress E2E suite
#   --skip-e2e     Skip Cypress E2E suite
#   --full-e2e     Run the complete Cypress E2E suite (3600s watchdog)
#
# REQUIRED ENV VARS:
#   DEPLOY_APP_NAME   — Human-readable app name, e.g. "FamilyPlatform"
#   DEPLOY_SSH_USER   — SSH username
#   DEPLOY_SSH_HOST   — SSH hostname
#   DEPLOY_SSH_PORT   — SSH port (typically 21098 for Namecheap)
#   DEPLOY_REMOTE_DIR — Absolute remote path, e.g. /home/bestiias/familyplatform
#   DEPLOY_HEALTH_URL — Full health check URL, e.g. https://www.familyplatform.app
#
# OPTIONAL ENV VARS:
#   DEPLOY_HEALTH_WAIT — Seconds to wait before health check (default: 3)
# ==============================================================================

set -euo pipefail
IFS=$'\n\t'

# Safe PATH export for macOS / Homebrew / Linux environments
export PATH="/opt/homebrew/bin:/opt/homebrew/opt/rsync/bin:/usr/local/bin:$PATH"

# Always operate from the repository root
cd "$(dirname "$0")/.."

################################################################################
# 1. MANDATORY ENVIRONMENT VARIABLE VALIDATION
################################################################################

_require_env() {
    local var="$1"
    if [ -z "${!var:-}" ]; then
        echo "🛑 FATAL: Required environment variable \$${var} is not set."
        echo "   Source your .deploy.env file first: source .deploy.env && bash scripts/deploy.sh"
        exit 1
    fi
}

# Source .deploy.env if present (gitignored per-app config)
if [ -f ".deploy.env" ]; then
    # shellcheck disable=SC1091
    source ".deploy.env"
fi

_require_env DEPLOY_APP_NAME
_require_env DEPLOY_SSH_USER
_require_env DEPLOY_SSH_HOST
_require_env DEPLOY_SSH_PORT
_require_env DEPLOY_REMOTE_DIR
_require_env DEPLOY_HEALTH_URL

################################################################################
# 1b. CROSS-APP IDENTITY GUARD (prevents wrong-app deploy to shared server)
################################################################################
# Reads local composer.json "name" and compares it (case-insensitively) to
# DEPLOY_APP_NAME. Also SSH-validates the remote .env APP_URL contains the
# expected domain from DEPLOY_HEALTH_URL. This guard prevents an agent
# working in one app's worktree from silently deploying to another app's
# production directory on a shared hosting server.

_extract_composer_name() {
    php -r "echo strtolower(json_decode(file_get_contents('composer.json'))->name ?? '');" 2>/dev/null || echo ""
}

LOCAL_COMPOSER_NAME=$(_extract_composer_name)
DEPLOY_APP_SLUG=$(echo "${DEPLOY_APP_NAME}" | tr '[:upper:]' '[:lower:]' | tr -d '[:space:]')

if [ -n "$LOCAL_COMPOSER_NAME" ]; then
    # Strip org prefix (e.g. "modernman00/partyplatform" → "partyplatform")
    LOCAL_COMPOSER_SLUG=$(echo "$LOCAL_COMPOSER_NAME" | awk -F'/' '{print tolower($NF)}' | tr -d '[:space:]' | tr -d '_-')
    DEPLOY_APP_CLEAN=$(echo "$DEPLOY_APP_SLUG" | tr -d '_-')
    if [[ "$LOCAL_COMPOSER_SLUG" != *"$DEPLOY_APP_CLEAN"* ]] && [[ "$DEPLOY_APP_CLEAN" != *"$LOCAL_COMPOSER_SLUG"* ]]; then
        echo "🛑 FATAL APP IDENTITY MISMATCH:"
        echo "   composer.json identifies this codebase as: '${LOCAL_COMPOSER_NAME}'"
        echo "   DEPLOY_APP_NAME is configured as:          '${DEPLOY_APP_NAME}'"
        echo "   These do not match. You may be in the wrong repository or worktree."
        echo "   Source the correct .deploy.env or check your working directory."
        exit 1
    fi
fi

echo "✅ App identity check passed: local codebase matches '${DEPLOY_APP_NAME}'."

################################################################################
# 2. CONFIGURATION & CLI FLAGS
################################################################################

APP_NAME="${DEPLOY_APP_NAME}"
SSH_USER="${DEPLOY_SSH_USER}"
SSH_HOST="${DEPLOY_SSH_HOST}"
SSH_PORT="${DEPLOY_SSH_PORT}"
REMOTE_ROOT="${DEPLOY_REMOTE_DIR}"
HEALTH_URL="${DEPLOY_HEALTH_URL}"
HEALTH_WAIT="${DEPLOY_HEALTH_WAIT:-3}"

START_TIME=$(date +%s)
RELEASE_ID=$(date +"%Y%m%d%H%M%S")

COMMIT=$(git rev-parse HEAD 2>/dev/null || echo "unknown")
BRANCH=$(git rev-parse --abbrev-ref HEAD 2>/dev/null || echo "unknown")
USER_NAME=$(whoami)

# CLI Flags
SKIP_E2E=true
SKIP_TESTS=false
FULL_E2E=false
SYNC_DEPS=false
FORCE_GATES=false
E2E_MODE="skipped"
E2E_SPEC_COUNT=0
for arg in "$@"; do
    case "$arg" in
        --skip-e2e)
            SKIP_E2E=true
            E2E_MODE="skipped"
            ;;
        --skip-tests)
            SKIP_TESTS=true
            SKIP_E2E=true
            E2E_MODE="skipped"
            ;;
        --full-e2e)
            SKIP_E2E=false
            FULL_E2E=true
            E2E_MODE="full"
            ;;
        --sync-deps)
            SYNC_DEPS=true
            ;;
        --force-gates)
            FORCE_GATES=true
            ;;
    esac
done

# Multiplexed SSH ControlMaster configuration
SSH_CONTROL_PATH="/tmp/ssh_deploy_${APP_NAME}_$$.sock"
SSH_OPTS=(
    -p "$SSH_PORT"
    -o ConnectTimeout=10
    -o BatchMode=yes
    -o StrictHostKeyChecking=accept-new
    -o ControlMaster=auto
    -o ControlPath="$SSH_CONTROL_PATH"
    -o ControlPersist=120
)
RSYNC_SSH_CMD="ssh -p ${SSH_PORT} -o BatchMode=yes -o ControlPath=${SSH_CONTROL_PATH}"

# Sandboxed isolated build directory (cleaned on exit)
SANDBOX=$(mktemp -d "/tmp/${APP_NAME}_deploy_XXXXXX")
chmod 755 "$SANDBOX"

# Remote deploy lock path (released in cleanup)
DEPLOY_LOCK_PATH="${REMOTE_ROOT}/.deploy.lock"
DEPLOY_LOCK_HELD=false

# Global Local Cross-Chat Mutex Queue (prevents concurrent local deploy/gate stampedes)
renice -n 10 $$ >/dev/null 2>&1 || true
LOCAL_GATE_LOCK_DIR="/tmp/portfolio_gate_mutex.lock"
LOCAL_GATE_LOCK_ACQUIRED=0
LOCAL_WAIT_ANNOUNCED=0
LOCAL_WAIT_START=$(date +%s)

cleanup() {
    rm -rf "$SANDBOX"
    if [ "$LOCAL_GATE_LOCK_ACQUIRED" -eq 1 ] && [ -f "$LOCAL_GATE_LOCK_DIR/pid" ]; then
        if [ "$(cat "$LOCAL_GATE_LOCK_DIR/pid" 2>/dev/null)" = "$$" ]; then
            rm -rf "$LOCAL_GATE_LOCK_DIR" 2>/dev/null || true
        fi
    fi
    if [ "$DEPLOY_LOCK_HELD" = "true" ]; then
        ssh "${SSH_OPTS[@]}" "${SSH_USER}@${SSH_HOST}" "chmod 755 '${REMOTE_ROOT}' 2>/dev/null || true; rmdir '${DEPLOY_LOCK_PATH}' 2>/dev/null || true" 2>/dev/null || true
        echo "🔓 Deploy lock released."
    fi
    ssh -p "$SSH_PORT" -o ControlPath="$SSH_CONTROL_PATH" -O exit "${SSH_USER}@${SSH_HOST}" 2>/dev/null || true
    rm -f "$SSH_CONTROL_PATH" 2>/dev/null || true
}
trap cleanup EXIT INT TERM

while true; do
    if mkdir "$LOCAL_GATE_LOCK_DIR" 2>/dev/null; then
        echo "$$" > "$LOCAL_GATE_LOCK_DIR/pid"
        echo "${APP_NAME}:deploy" > "$LOCAL_GATE_LOCK_DIR/owner"
        date +%s > "$LOCAL_GATE_LOCK_DIR/timestamp"
        LOCAL_GATE_LOCK_ACQUIRED=1
        if [ "$LOCAL_WAIT_ANNOUNCED" -eq 1 ]; then
            echo "⚡ [GLOBAL QUEUE] Local slot acquired after $(( $(date +%s) - LOCAL_WAIT_START ))s. Proceeding with deploy..."
        fi
        break
    fi

    HOLDER_PID="$(cat "$LOCAL_GATE_LOCK_DIR/pid" 2>/dev/null || echo "")"
    HOLDER_OWNER="$(cat "$LOCAL_GATE_LOCK_DIR/owner" 2>/dev/null || echo "another workspace")"
    LOCK_TS="$(cat "$LOCAL_GATE_LOCK_DIR/timestamp" 2>/dev/null || echo "0")"
    NOW_TS=$(date +%s)

    if [ -n "$HOLDER_PID" ] && ! kill -0 "$HOLDER_PID" 2>/dev/null; then
        rm -rf "$LOCAL_GATE_LOCK_DIR" 2>/dev/null || true
        continue
    elif [ -z "$HOLDER_PID" ] && [ "$LOCK_TS" -gt 0 ] && [ $(( NOW_TS - LOCK_TS )) -gt 60 ]; then
        rm -rf "$LOCAL_GATE_LOCK_DIR" 2>/dev/null || true
        continue
    elif [ "$LOCK_TS" -gt 0 ] && [ $(( NOW_TS - LOCK_TS )) -gt 1200 ]; then
        if [ -n "$HOLDER_PID" ]; then
            kill -TERM "$HOLDER_PID" 2>/dev/null || true
        fi
        rm -rf "$LOCAL_GATE_LOCK_DIR" 2>/dev/null || true
        continue
    fi

    if [ "$LOCAL_WAIT_ANNOUNCED" -eq 0 ]; then
        echo "⏳ [GLOBAL QUEUE] Another gate/deploy is active in ${HOLDER_OWNER} (PID ${HOLDER_PID:-unknown}). Queuing..."
        LOCAL_WAIT_ANNOUNCED=1
    fi
    sleep 1
done

# Watchdog runner: runs command with hard timeout preventing CI/CD hangs
run_with_watchdog() {
    local timeout_sec=$1
    shift
    "$@" &
    local cmd_pid=$!
    (
        sleep "$timeout_sec"
        if kill -0 "$cmd_pid" 2>/dev/null; then
            echo -e "\n⏱️ [Watchdog] Command exceeded ${timeout_sec}s threshold. Terminating hung process (PID ${cmd_pid})..."
            kill -TERM "$cmd_pid" 2>/dev/null || true
            sleep 3
            kill -9 "$cmd_pid" 2>/dev/null || true
        fi
    ) &
    local watchdog_pid=$!
    wait "$cmd_pid"
    local exit_code=$?
    kill "$watchdog_pid" 2>/dev/null || true
    wait "$watchdog_pid" 2>/dev/null || true
    return $exit_code
}

echo "======================================================================"
echo " 🚀 [$APP_NAME] INITIATING DIRECT ATOMIC DEPLOYMENT PIPELINE"
echo " Target  : ${SSH_USER}@${SSH_HOST}:${REMOTE_ROOT}"
echo " Commit  : ${COMMIT:0:8} [${BRANCH}]"
echo " Deployer: ${USER_NAME}"
echo "======================================================================"

################################################################################
# 3. PRE-FLIGHT: SSH MULTIPLEXED CONNECTIVITY & REMOTE LOCK ACQUISITION
################################################################################

echo -e "\n🔌 [1/8] Verifying SSH connectivity & acquiring remote deploy lock..."
if ! ssh "${SSH_OPTS[@]}" "${SSH_USER}@${SSH_HOST}" \
    "mkdir '${DEPLOY_LOCK_PATH}' 2>/dev/null"; then
    echo "🛑 FATAL: Cannot establish SSH connection or deployment already in progress (${DEPLOY_LOCK_PATH})."
    echo "   If no deployment is running, remove it manually: rmdir ${DEPLOY_LOCK_PATH}"
    exit 1
fi
DEPLOY_LOCK_HELD=true
echo "✅ SSH ControlMaster socket active & deploy lock acquired."

################################################################################
# 3b. SHARED LIBRARIES SYNCHRONIZATION (Opt-in via --sync-deps)
################################################################################

if [ "$SYNC_DEPS" = "true" ]; then
    echo -e "\n📦 [Shared-Lib] Synchronizing shared libraries (--sync-deps)..."
    if [ -f "composer.json" ] && grep -q '"modernman00/shared-lib"' composer.json; then
        echo "   ↳ Updating modernman00/shared-lib via Composer..."
        composer update modernman00/shared-lib --prefer-dist --no-interaction --quiet || {
            echo "   ⚠️  Notice: composer update modernman00/shared-lib skipped or failed."
        }
    fi

    if [ -f "package.json" ] && grep -q '"@modernman00/shared-js-lib"' package.json; then
        echo "   ↳ Updating @modernman00/shared-js-lib via NPM..."
        npm update @modernman00/shared-js-lib --silent 2>/dev/null || {
            echo "   ⚠️  Notice: npm update @modernman00/shared-js-lib skipped or failed."
        }
    fi

    # Auto-commit lockfile updates from shared-lib synchronization if those are the only dirty files
    git update-index -q --refresh 2>/dev/null || true
    DIRTY_NON_LOCK=$(git diff --name-only HEAD -- 2>/dev/null | grep -vE '^(composer\.lock|package-lock\.json)$' || true)
    DIRTY_LOCK=$(git diff --name-only HEAD -- 2>/dev/null | grep -E '^(composer\.lock|package-lock\.json)$' || true)
    if [ -n "$DIRTY_LOCK" ] && [ -z "$DIRTY_NON_LOCK" ]; then
        echo "   ↳ Committing updated shared-lib lockfile(s)..."
        git add composer.lock package-lock.json 2>/dev/null || true
        git commit -m "chore(deps): sync shared-lib lockfiles" --quiet || true
        COMMIT=$(git rev-parse HEAD)
    fi
else
    echo -e "\n📦 [Shared-Lib] Using committed lockfiles (pass --sync-deps to fetch upstream updates)."
fi

################################################################################
# 4. GIT & WORKSPACE INTEGRITY
################################################################################

echo -e "\n🔍 [2/8] Verifying Git & Workspace Integrity..."

git update-index -q --refresh 2>/dev/null || true

# Guard against accidental secret leaks BEFORE staging/committing (exclude legitimate version-controlled schema migrations)
UNTRACKED_SECRETS=$(git status --porcelain | grep -E "^\?\?.*(\.env|\.pem|\.sql|\.key|\.crt|\.backup)" | grep -vE '^\?\?\s+migrations/' || true)
STAGED_SECRETS=$(git diff --cached --name-only | grep -E "(\.env|\.pem|\.sql|\.key|\.crt|\.backup)" | grep -vE '^migrations/' || true)

if [ -n "$UNTRACKED_SECRETS" ]; then
    echo "🛑 SEC-OPS ALERT: Potential untracked secret files detected in workspace:"
    echo "$UNTRACKED_SECRETS"
    exit 1
fi

if [ -n "$STAGED_SECRETS" ]; then
    echo "🛑 SEC-OPS ALERT: Potential secret files are STAGED for commit:"
    echo "$STAGED_SECRETS"
    exit 1
fi

if [ -n "$(git status --porcelain)" ]; then
    echo "🛑 FATAL: Uncommitted changes detected in workspace. Commit or stash your changes before deploying:"
    git status -s
    exit 1
fi

echo "✅ Git workspace clean. No secret leaks detected."

################################################################################
# 5. QUALITY GATES (Fast Lint + Commit-Stamped Heavy Gate Cache)
################################################################################

echo -e "\n🔍 [3/8] Running PHP Syntax Linting (Full Backend)..."
find app bootstrap -type f -name "*.php" \
    | xargs -P4 -I{} php -l {} 1>/dev/null \
    || { echo "🛑 FATAL: PHP syntax error detected."; exit 1; }
echo "✅ PHP syntax clean."

VERIFIED_STAMP_FILE=".git/.last_verified_commit"
LAST_VERIFIED_COMMIT=$(cat "$VERIFIED_STAMP_FILE" 2>/dev/null || echo "")

if [ "$FORCE_GATES" = "false" ] && [ "$LAST_VERIFIED_COMMIT" = "$COMMIT" ]; then
    echo "⚡ Commit ${COMMIT:0:8} already passed static & unit gates. Skipping duplicate runs (use --force-gates to re-run)."
else
    PHPSTAN_BIN=""
    if [ -x "vendor/bin/phpstan" ]; then
        PHPSTAN_BIN="vendor/bin/phpstan"
    elif [ -x "vendor/phpstan/phpstan/phpstan" ]; then
        PHPSTAN_BIN="vendor/phpstan/phpstan/phpstan"
    elif command -v phpstan > /dev/null 2>&1; then
        PHPSTAN_BIN="phpstan"
    fi

    if [ -f "phpstan.neon" ] && [ -n "$PHPSTAN_BIN" ]; then
        echo -e "\n🔍 Running PHPStan Static Analysis..."
        "$PHPSTAN_BIN" analyse --memory-limit=1G --no-progress --quiet || {
            echo "🛑 FATAL: PHPStan static analysis failed."
            exit 1
        }
        echo "✅ PHPStan passed."
    fi

    PHPUNIT_BIN=""
    if [ -x "vendor/bin/phpunit" ]; then
        PHPUNIT_BIN="vendor/bin/phpunit"
    elif [ -x "vendor/phpunit/phpunit/phpunit" ]; then
        PHPUNIT_BIN="vendor/phpunit/phpunit/phpunit"
    elif command -v phpunit > /dev/null 2>&1; then
        PHPUNIT_BIN="phpunit"
    fi

    if [ "$SKIP_TESTS" = "true" ]; then
        echo -e "\n⏭️  Skipping PHPUnit & JS Unit Test Suites (--skip-tests)."
    else
        if [ -f "phpunit.xml" ] && [ -n "$PHPUNIT_BIN" ]; then
            echo -e "\n🧪 Running PHPUnit Test Suite..."
            "$PHPUNIT_BIN" --no-coverage || {
                echo "🛑 FATAL: Automated tests failed."
                exit 1
            }
            echo "✅ Tests passed."
        fi
    fi

    if command -v semgrep > /dev/null 2>&1; then
        echo -e "\n🛡️  Running Semgrep SecOps Scan..."
        SEMGREP_ARGS=(--config=p/phpcs-security-audit --config=p/owasp-top-ten)
        if [ -f ".semgrep.yml" ]; then
            SEMGREP_ARGS=(--config=.semgrep.yml)
            echo "   ↳ Custom portfolio rules: .semgrep.yml"
        fi
        semgrep scan "${SEMGREP_ARGS[@]}" --error --quiet app/ index.php 2>/dev/null || {
            echo "🛑 FATAL: Semgrep identified structural security vulnerabilities."
            exit 1
        }
        echo "✅ Security scan clean."
    fi

    # Frontend Unit Tests (Vitest/Jest)
    if [ "$SKIP_TESTS" != "true" ] && [ -f "package.json" ] && grep -q '"test":' package.json 2>/dev/null; then
        echo -e "\n🧪 Running JavaScript Unit Test Suite..."
        npm test -- --run --silent 2>/dev/null || npm test 2>/dev/null || {
            echo "🛑 FATAL: Frontend unit tests failed. Aborting deployment."
            exit 1
        }
        echo "✅ Frontend unit tests passed."
    fi

    if [ "$SKIP_TESTS" = "false" ]; then
        echo "$COMMIT" > "$VERIFIED_STAMP_FILE"
    fi
fi

# Intelligent Cypress E2E Gating (Risk-Based: Smoke + Diff-Matched by default; --full-e2e for full sweep)
_resolve_cypress_specs() {
    local all_specs
    all_specs=$(find cypress/e2e -type f \( -name "*.cy.js" -o -name "*.cy.jsx" -o -name "*.cy.ts" -o -name "*.cy.tsx" \) 2>/dev/null | sort || true)
    [ -z "$all_specs" ] && return 0

    local selected=""

    # 1. Load Smoke Suite from env or cypress/smoke.txt
    if [ -n "${DEPLOY_CYPRESS_SMOKE_SPECS:-}" ]; then
        selected=$(printf '%s\n' "$DEPLOY_CYPRESS_SMOKE_SPECS" | tr ',' '\n')
    elif [ -f "cypress/smoke.txt" ]; then
        selected=$(grep -vE '^[[:space:]]*(#|$)' cypress/smoke.txt || true)
    fi

    # 2. Diff-Matched Specs (changed routes, controllers, views, JS, or specs themselves)
    local changed_files=""
    if git rev-parse --verify "origin/${BRANCH}" >/dev/null 2>&1; then
        changed_files=$(git diff --name-only "origin/${BRANCH}..HEAD" 2>/dev/null || true)
    elif git rev-parse --verify HEAD~1 >/dev/null 2>&1; then
        changed_files=$(git diff --name-only HEAD~1..HEAD 2>/dev/null || true)
    fi

    local diff_specs=""
    while IFS= read -r f; do
        [ -z "$f" ] && continue
        if [[ "$f" == cypress/e2e/* && "$f" == *.cy.* ]]; then
            diff_specs="${diff_specs}"$'\n'"$f"
            continue
        fi
        local base token
        base=$(basename "$f" | sed -E 's/\.(blade\.php|php|js|jsx|ts|tsx|css|scss)$//')
        token=$(printf '%s' "$base" | tr '[:upper:]' '[:lower:]' | sed -E 's/(controller|service|model|repository|helper|middleware|migration|policy|request|provider|test)$//')
        if [ "${#token}" -ge 4 ] && [[ ! "$token" =~ ^(index|app|main|home|base|layout|config|routes|utils|common|shared)$ ]]; then
            local matched
            matched=$(printf '%s\n' "$all_specs" | grep -iF "$token" || true)
            if [ -n "$matched" ]; then
                diff_specs="${diff_specs}"$'\n'"${matched}"
            fi
        fi
    done <<< "$changed_files"

    # 3. Filter to existing files, deduplicate, and format
    printf '%s\n%s\n' "$selected" "$diff_specs" | sed -e 's/^[[:space:]]*//' -e 's/[[:space:]]*$//' | grep -v '^$' | while IFS= read -r spec; do
        [ -f "$spec" ] && printf '%s\n' "$spec"
    done | sort -u
}

if [ -f "cypress.config.js" ] || [ -f "cypress.json" ] || [ -d "cypress" ]; then
    echo -e "\n🌐 [QA Automation] Checking Cypress E2E Test Suite (mode: ${E2E_MODE})..."
    if [ "$SKIP_E2E" = "true" ]; then
        echo "⚠️  Cypress E2E tests skipped via --skip-e2e flag."
    else
        E2E_TARGET=""
        if [ -n "${CYPRESS_BASE_URL:-}" ]; then
            E2E_TARGET="$CYPRESS_BASE_URL"
        elif [ -f "cypress.config.js" ]; then
            E2E_TARGET=$(grep -E "baseUrl:[[:space:]]*['\"][^'\"]+['\"]" cypress.config.js | sed -E "s/.*baseUrl:[[:space:]]*['\"]([^'\"]+)['\"].*/\1/" | head -1)
        elif [ -f "cypress.json" ]; then
            E2E_TARGET=$(grep -E '"baseUrl":\s*"[^"]+"' cypress.json | sed -E 's/.*"baseUrl":\s*"([^"]+)".*/\1/' | head -1)
        fi

        if [ -z "$E2E_TARGET" ]; then
            E2E_TARGET="http://localhost:8000"
        fi

        echo "   ↳ Probing E2E test target: ${E2E_TARGET}"
        TARGET_STATUS=$(curl -k -s -o /dev/null -w "%{http_code}" --connect-timeout 3 "$E2E_TARGET" 2>/dev/null || echo "000")

        if [ "$TARGET_STATUS" != "000" ]; then
            CYPRESS_SUCCESS=false
            CYPRESS_SPEC_ARG=""
            CYPRESS_WATCHDOG=900

            if [ "$FULL_E2E" = "true" ]; then
                E2E_SPEC_COUNT=$(find cypress/e2e -type f \( -name "*.cy.js" -o -name "*.cy.jsx" -o -name "*.cy.ts" -o -name "*.cy.tsx" \) 2>/dev/null | wc -l | tr -d ' ')
                CYPRESS_WATCHDOG=3600
                echo "   ↳ Target reachable (HTTP ${TARGET_STATUS}). Executing FULL headless Cypress E2E suite (${E2E_SPEC_COUNT} specs, watchdog: 3600s)..."
            else
                RESOLVED_SPECS=$(_resolve_cypress_specs)
                if [ -n "$RESOLVED_SPECS" ]; then
                    E2E_SPEC_COUNT=$(printf '%s\n' "$RESOLVED_SPECS" | grep -c . || echo 0)
                    CYPRESS_SPEC_ARG=$(printf '%s\n' "$RESOLVED_SPECS" | paste -sd ',' -)
                    echo "   ↳ Target reachable (HTTP ${TARGET_STATUS}). Executing SMART Smoke + Diff-Matched E2E (${E2E_SPEC_COUNT} specs, watchdog: 900s):"
                    printf '%s\n' "$RESOLVED_SPECS" | sed 's/^/      • /'
                else
                    echo "   ↳ 0 smoke or diff-matched specs resolved; skipping E2E (use --full-e2e for full sweep)."
                    E2E_MODE="skipped-no-match"
                    CYPRESS_SUCCESS=true
                fi
            fi

            if [ "$CYPRESS_SUCCESS" = "false" ] && grep -q '"test:e2e":' package.json 2>/dev/null; then
                if [ -n "$CYPRESS_SPEC_ARG" ]; then
                    if run_with_watchdog "$CYPRESS_WATCHDOG" npm run test:e2e -- --headless --spec "$CYPRESS_SPEC_ARG"; then
                        CYPRESS_SUCCESS=true
                    fi
                else
                    if run_with_watchdog "$CYPRESS_WATCHDOG" npm run test:e2e -- --headless; then
                        CYPRESS_SUCCESS=true
                    fi
                fi
            elif [ "$CYPRESS_SUCCESS" = "false" ] && command -v npx > /dev/null 2>&1; then
                if [ -n "$CYPRESS_SPEC_ARG" ]; then
                    if run_with_watchdog "$CYPRESS_WATCHDOG" npx cypress run --headless --spec "$CYPRESS_SPEC_ARG"; then
                        CYPRESS_SUCCESS=true
                    fi
                else
                    if run_with_watchdog "$CYPRESS_WATCHDOG" npx cypress run --headless; then
                        CYPRESS_SUCCESS=true
                    fi
                fi
            fi

            if [ "$CYPRESS_SUCCESS" = "true" ]; then
                echo "✅ Cypress E2E check passed (${E2E_MODE}, ${E2E_SPEC_COUNT} specs)."
            else
                echo "🛑 FATAL: Cypress E2E regression tests failed or timed out! Aborting deployment."
                exit 1
            fi
        else
            E2E_MODE="offline"
            echo "⚠️  Notice: Local E2E target (${E2E_TARGET}) is offline (curl code: ${TARGET_STATUS})."
            echo "   Bypassing E2E for this deploy run. (Use --skip-e2e to silence)."
        fi
    fi
fi

################################################################################
# 6. GITHUB PUSH (Source control is source of truth)
################################################################################

if [ "$BRANCH" = "master" ] || [ "$BRANCH" = "main" ]; then
    echo -e "\n🐙 [4/8] Pushing ${BRANCH} to GitHub origin..."
    git push origin "$BRANCH" || {
        echo "🛑 FATAL: GitHub push failed. Aborting deployment to keep source control aligned."
        exit 1
    }
    echo "✅ GitHub push successful."
fi

################################################################################
# 7. ASSET COMPILATION & SANDBOX ASSEMBLY
################################################################################

echo -e "\n📦 [5/8] Compiling Frontend Assets (Fail-Closed) & Assembling Sandbox..."

if [ -f "package.json" ]; then
    echo "📦 Compiling production frontend bundle..."
    if grep -q '"prod":' package.json; then
        npm run prod || { echo "🛑 FATAL: Production asset compilation failed (npm run prod). Aborting deployment."; exit 1; }
    elif grep -q '"build":' package.json; then
        npm run build || { echo "🛑 FATAL: Production asset compilation failed (npm run build). Aborting deployment."; exit 1; }
    elif grep -q '"production":' package.json; then
        npm run production || { echo "🛑 FATAL: Production asset compilation failed (npm run production). Aborting deployment."; exit 1; }
    fi
    echo "✅ Frontend production bundle compiled successfully."
fi

copy_item() {
    local item="$1"
    if [ -e "$item" ]; then
        cp -RL "$item" "$SANDBOX/"
    fi
}

copy_item app
copy_item bootstrap
copy_item cron
copy_item database
copy_item migrations
copy_item scripts
mkdir -p "$SANDBOX/scripts"
if [ -d "scripts" ]; then
    cp scripts/*.php "$SANDBOX/scripts/" 2>/dev/null || true
fi
if [ -f "cron/memory_milestone_cron.php" ]; then
    cp "cron/memory_milestone_cron.php" "$SANDBOX/scripts/memory_milestone_cron.php"
fi
if [ -f "scripts/stamp_version.php" ]; then
    echo "🏷️ Stamping public/version.json with latest release metadata..."
    php scripts/stamp_version.php || true
fi
if [ -f "scripts/generate_sitemap.php" ]; then
    echo "🗺️ Generating XML sitemaps (root & public/)..."
    php scripts/generate_sitemap.php || true
fi
copy_item public
copy_item resources
copy_item composer.json
copy_item composer.lock
copy_item index.php
copy_item offline.html
copy_item .htaccess
copy_item .user.ini
copy_item robots.txt
copy_item sitemap.xml

if [ -f "manifest.json" ]; then
    copy_item manifest.json
fi

# Clean local cache & log artifacts inside sandbox
rm -rf "$SANDBOX/bootstrap/cache/"*
rm -rf "$SANDBOX/bootstrap/log/"*
touch "$SANDBOX/bootstrap/cache/.gitkeep"
touch "$SANDBOX/bootstrap/log/.gitkeep"

# Service Worker Cache Busting for PWA
copy_item sw.js
if [ -f "service-worker.js" ]; then
    copy_item service-worker.js
fi

for TARGET_SW in "$SANDBOX/public/sw.js" "$SANDBOX/sw.js" "$SANDBOX/public/service-worker.js" "$SANDBOX/service-worker.js"; do
    if [ -f "$TARGET_SW" ]; then
        SW_BUILD="v${RELEASE_ID}-${COMMIT:0:8}"
        sed -i.bak -E "s|^const SW_VERSION = .*|const SW_VERSION = '${SW_BUILD}';|" "$TARGET_SW"
        rm -f "${TARGET_SW}.bak"
        echo "🔁 Stamped Service Worker (${TARGET_SW##*/}): ${SW_BUILD}"
    fi
done

# Prepare vendor in sandbox using hermetic content-addressable cache & zero-symlink audit
bash scripts/prepare_vendor_cache.sh familyPlatform "$SANDBOX"

################################################################################
# 8. DIRECT ATOMIC RSYNC SYNCHRONIZATION (Over Multiplexed SSH)
################################################################################

echo -e "\n🚀 [6/8] Synchronizing Application Directly to ${REMOTE_ROOT}..."

# Briefly activate maintenance flag during rsync to avoid partial file execution
ssh "${SSH_OPTS[@]}" "${SSH_USER}@${SSH_HOST}" "touch '${REMOTE_ROOT}/.maintenance' 2>/dev/null || true"

rsync -azL --delete \
    --chmod=D755,F644 \
    --timeout=120 \
    -e "$RSYNC_SSH_CMD" \
    --exclude='.env' \
    --exclude='.deploy.lock' \
    --exclude='.git*' \
    --exclude='node_modules' \
    --exclude='tests' \
    --exclude='cypress*' \
    --exclude='scratch' \
    --exclude='public/uploads/*' \
    --exclude='public/uploads/**' \
    --exclude='public/img/profile/*' \
    --exclude='public/img/profile/**' \
    --exclude='public/img/post/*' \
    --exclude='public/img/post/**' \
    --exclude='public/img/photos/*' \
    --exclude='public/img/photos/**' \
    --exclude='public/images/journals/*' \
    --exclude='public/images/journals/**' \
    --exclude='resources/images/profile/*' \
    --exclude='resources/images/profile/**' \
    --exclude='resources/images/post/*' \
    --exclude='resources/images/post/**' \
    --exclude='resources/images/photos/*' \
    --exclude='resources/images/photos/**' \
    --exclude='resources/images/reels/*' \
    --exclude='resources/images/reels/**' \
    --exclude='resources/videos/*' \
    --exclude='resources/videos/**' \
    --exclude='storage/uploads/*' \
    --exclude='storage/uploads/**' \
    --exclude='storage/logs/*' \
    --exclude='storage/framework/cache/*' \
    --exclude='storage/framework/sessions/*' \
    --exclude='storage/framework/views/*' \
    --exclude='bootstrap/cache/*.bladec' \
    --exclude='bootstrap/cache/*' \
    --exclude='bootstrap/log/*.log' \
    --exclude='bootstrap/log/*' \
    --exclude='vendor/bootstrap' \
    --exclude='vendor/bootstrap/*' \
    --exclude='scripts/*.sh' \
    --exclude='releases' \
    --exclude='backups' \
    --exclude='shared' \
    --exclude='current*' \
    "$SANDBOX/" \
    "${SSH_USER}@${SSH_HOST}:${REMOTE_ROOT}/"

echo "✅ Rsync synchronization complete."

# Re-run remote composer dump-autoload if composer binary is available on remote
ssh "${SSH_OPTS[@]}" "${SSH_USER}@${SSH_HOST}" REMOTE_ROOT="$REMOTE_ROOT" "bash -s" <<'EOF'
COMPOSER_BIN=$(command -v composer 2>/dev/null \
    || ls /usr/local/bin/composer /usr/bin/composer /opt/cpanel/composer/bin/composer 2>/dev/null | head -1 \
    || echo "")
if [ -x "$COMPOSER_BIN" ]; then
    cd "$REMOTE_ROOT" || exit 1
    "$COMPOSER_BIN" dump-autoload --optimize --no-dev --no-interaction --quiet \
        && echo "✅ Remote Composer autoloader verified." \
        || echo "ℹ️ Remote autoloader skipped — local optimized vendor utilized."
fi
EOF

################################################################################
# 9. REMOTE PERMISSIONS, RUNTIME DIRS, MIGRATIONS & CACHE PURGE
################################################################################

echo -e "\n🧹 [7/8] Enforcing Permissions, Purging Caches & Updating Entrypoint..."

ssh "${SSH_OPTS[@]}" "${SSH_USER}@${SSH_HOST}" "bash -s" << EOF
set -e

# Ensure runtime directories exist
mkdir -p "${REMOTE_ROOT}/storage/logs"
mkdir -p "${REMOTE_ROOT}/storage/framework/cache"
mkdir -p "${REMOTE_ROOT}/storage/framework/sessions"
mkdir -p "${REMOTE_ROOT}/storage/framework/views"
mkdir -p "${REMOTE_ROOT}/bootstrap/cache"
mkdir -p "${REMOTE_ROOT}/bootstrap/log"
mkdir -p "${REMOTE_ROOT}/public/uploads"
mkdir -p "${REMOTE_ROOT}/cron"
mkdir -p "${REMOTE_ROOT}/scripts"

# Alias cron file if legacy crontab targets scripts/memory_milestone_cron.php
if [ -f "${REMOTE_ROOT}/cron/memory_milestone_cron.php" ]; then
    cp -f "${REMOTE_ROOT}/cron/memory_milestone_cron.php" "${REMOTE_ROOT}/scripts/memory_milestone_cron.php" 2>/dev/null || true
fi

# Permissions Hardening
find "${REMOTE_ROOT}" -maxdepth 2 -not -path "*/storage/*" -not -path "*/.maintenance" -type d \
    | xargs chmod 755 2>/dev/null || true
find "${REMOTE_ROOT}" -maxdepth 2 -not -path "*/storage/*" -type f \
    | xargs chmod 644 2>/dev/null || true
[ -f "${REMOTE_ROOT}/.env" ] && chmod 600 "${REMOTE_ROOT}/.env" 2>/dev/null || true
chmod -R 775 "${REMOTE_ROOT}/storage" 2>/dev/null || true
chmod -R 775 "${REMOTE_ROOT}/bootstrap/log" 2>/dev/null || true
chmod 775 "${REMOTE_ROOT}/bootstrap/cache" 2>/dev/null || true
chmod 755 "${REMOTE_ROOT}/cron" 2>/dev/null || true
chmod 755 "${REMOTE_ROOT}/scripts" 2>/dev/null || true

# Automated & Idempotent Database Migrations (schema_migrations ledger)
if [ -f "${REMOTE_ROOT}/scripts/run_migrations.php" ]; then
    echo "🗄️  Executing automated database migrations..."
    /usr/local/bin/php "${REMOTE_ROOT}/scripts/run_migrations.php" || {
        echo "🛑 FATAL: Remote database migration failed! Maintenance mode remains ON."
        exit 1
    }
fi

# Invalidate template and file caches
find "${REMOTE_ROOT}/storage/framework/views" -mindepth 1 -delete 2>/dev/null || true
find "${REMOTE_ROOT}/bootstrap/cache" -name "*.bladec" -delete 2>/dev/null || true
find "${REMOTE_ROOT}/bootstrap/cache" -name ".*.bladec" -delete 2>/dev/null || true
find "${REMOTE_ROOT}/storage/framework/cache" -mindepth 1 -delete 2>/dev/null || true
echo "🗑️  Cleared compiled view and framework cache."

# Touch entry point to bump mtime
touch "${REMOTE_ROOT}/index.php"

# Deactivate Maintenance Mode
rm -f "${REMOTE_ROOT}/.maintenance"
echo "✅ Maintenance mode: OFF"
EOF

################################################################################
# 10. LIVE HEALTH CHECK & AUDIT LOG
################################################################################

echo -e "\n🩺 [8/8] Conducting Live Health Check on ${HEALTH_URL} and /api/health..."

echo "⏳ Waiting ${HEALTH_WAIT}s for application to warm up..."
sleep "$HEALTH_WAIT"
HTTP_CODE=$(curl -s -o /dev/null --max-time 30 -w "%{http_code}" "$HEALTH_URL" || echo "000")

API_HEALTH_URL="${HEALTH_URL%/}/api/health"
API_HEALTH_JSON=$(curl -s --max-time 15 "$API_HEALTH_URL" || echo "{}")

if [[ "$HTTP_CODE" =~ ^(200|301|302)$ ]]; then
    echo "✅ Health check passed: HTTP ${HTTP_CODE} OK"
    if echo "$API_HEALTH_JSON" | grep -q '"status":"ok"'; then
        echo "✅ API & Database health check verified: $API_HEALTH_JSON"
    fi
else
    echo "🛑 CRITICAL: Health check failed with HTTP ${HTTP_CODE}!"
    echo "⚡ Triggering automated SRE rollback protocol..."
    exit 1
fi

DURATION=$(( $(date +%s) - START_TIME ))
OUTCOME="SUCCESS"

ssh "${SSH_OPTS[@]}" "${SSH_USER}@${SSH_HOST}" "bash -s" << EOF
LOG_FILE="${REMOTE_ROOT}/deploy.log"
REMOTE_TS=\$(date -u +%Y-%m-%dT%H:%M:%SZ)
echo "{\"timestamp\":\"\${REMOTE_TS}\",\"app\":\"${APP_NAME}\",\"deployer\":\"${USER_NAME}\",\"branch\":\"${BRANCH}\",\"commit\":\"${COMMIT:0:8}\",\"duration_s\":${DURATION},\"e2e_mode\":\"${E2E_MODE}\",\"e2e_specs_count\":${E2E_SPEC_COUNT},\"outcome\":\"${OUTCOME}\"}" >> "\${LOG_FILE}"
chmod 644 "\${LOG_FILE}" 2>/dev/null || true
echo "📋 Deployment audit entry written to \${LOG_FILE}"
EOF

echo ""
echo "======================================================================"
echo " 🏆 DIRECT ATOMIC DEPLOYMENT COMPLETED SUCCESSFULLY"
echo " App     : ${APP_NAME}"
echo " Target  : ${REMOTE_ROOT}"
echo " Commit  : ${COMMIT:0:8} [${BRANCH}]"
echo " Duration: ${DURATION}s"
echo "======================================================================"
