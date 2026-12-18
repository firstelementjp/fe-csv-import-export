#!/usr/bin/env bash
#
# Creates or updates draft release-announcement posts on the company WordPress site.
#
# Creates the Japanese draft first (when a JA announcement body exists), then
# the English draft linked via the Polylang `translations` field. With Polylang
# Pro the two posts are linked automatically; with the free Polylang plugin
# the fields are ignored and the posts must be linked manually.
#
# Required env: WP_BASE_URL, WP_USERNAME, WP_APP_PASSWORD, PLUGIN_NAME,
#               GITHUB_REF_NAME, GITHUB_REPOSITORY
# Optional env: WP_CATEGORY_ID (fallback for both languages),
#               WP_JA_CATEGORY_ID, WP_EN_CATEGORY_ID (per-language term IDs),
#               ANNOUNCE_TARGET_LANG (all, ja, or en; default all),
#               WP_UPDATE_JA_POST_ID / WP_UPDATE_EN_POST_ID (update existing posts)
#
# Announcement bodies are concise, user-facing Markdown files prepared
# during release prep:
#   .github/announce/<tag>.ja.md
#   .github/announce/<tag>.en.md
# Post titles are "<fixed prefix> <tag> <suffix>" with an optional
# release highlight appended after a pipe. Highlights are read from
# single-line files created during release prep:
#   .github/announce/<tag>.ja.txt
#   .github/announce/<tag>.en.txt
# The pipe and highlight are omitted when the file is absent.
set -euo pipefail

VERSION="${GITHUB_REF_NAME#v}"
RELEASE_URL="https://github.com/${GITHUB_REPOSITORY}/releases/tag/${GITHUB_REF_NAME}"
API_URL="${WP_BASE_URL%/}/wp-json/wp/v2/posts"
ANNOUNCE_DIR=".github/announce"
TARGET_LANG="${ANNOUNCE_TARGET_LANG:-all}"
case "${TARGET_LANG}" in
    all|ja|en) ;;
    *)
        echo "Invalid ANNOUNCE_TARGET_LANG: ${TARGET_LANG} (expected all, ja, or en)" >&2
        exit 1
        ;;
esac

# Normalizes Markdown headings to plain H2 headings and removes emoji
# prefixes, even when source material uses emoji-coded changelog sections.
normalize_announcement_headings() {
    node -e '
        let input = "";
        process.stdin.on("data", (chunk) => { input += chunk; });
        process.stdin.on("end", () => {
            const normalized = input
                .replace(/^#{1,6}\s+/gm, "## ")
                .replace(/^(##\s+)(?:(?:\p{Extended_Pictographic}|\uFE0F|\u20E3|\u200D)\s*)+/gmu, "$1");
            process.stdout.write(normalized);
        });
    '
}

# Reads a curated announcement body and normalizes its headings.
# Args: lang
read_announcement_body() {
    local lang="$1" file
    file="${ANNOUNCE_DIR}/${GITHUB_REF_NAME}.${lang}.md"
    if [ ! -f "${file}" ]; then
        echo "::warning::No ${file}; skipping ${lang} draft." >&2
        return 1
    fi
    if [ ! -s "${file}" ]; then
        echo "::warning::${file} is empty; skipping ${lang} draft." >&2
        return 1
    fi
    normalize_announcement_headings <"${file}"
}

# Converts Markdown on stdin-argument to HTML using marked.
md_to_html() {
    local tmp
    tmp="$(mktemp)"
    printf '%s\n' "$1" >"${tmp}"
    npx --yes marked@15 "${tmp}"
    rm -f "${tmp}"
}

# Creates or updates a draft post and prints the API response JSON.
# Args: title content lang [translations-json] [category-term-id] [post-id]
save_draft() {
    local title="$1" content="$2" lang="$3" translations="${4:-null}"
    local category="${5:-}" post_id="${6:-}" endpoint payload
    if [ -z "${category}" ]; then
        category="${WP_CATEGORY_ID:-null}"
    fi
    if [ -z "${category}" ]; then
        category="null"
    fi
    endpoint="${API_URL}"
    if [ -n "${post_id}" ]; then
        endpoint="${API_URL}/${post_id}"
    fi

    payload="$(jq -n \
        --arg title "${title}" \
        --arg content "${content}" \
        --arg lang "${lang}" \
        --argjson category "${category}" \
        --argjson translations "${translations}" \
        '{
            title: $title,
            content: $content,
            status: "draft",
            lang: $lang
        }
        + (if $category then { categories: [ $category ] } else {} end)
        + (if $translations then { translations: $translations } else {} end)')"

    curl -sfS -u "${WP_USERNAME}:${WP_APP_PASSWORD}" \
        -X POST "${endpoint}" \
        -H "Content-Type: application/json" \
        -d "${payload}"
}

JA_POST_ID=""
if [ "${TARGET_LANG}" = "all" ] || [ "${TARGET_LANG}" = "ja" ]; then
    if JA_NOTES_MD="$(read_announcement_body ja)"; then
        JA_NOTES_HTML="$(md_to_html "${JA_NOTES_MD}")"
        JA_TITLE="WordPress向けCSVインポート・エクスポート「${PLUGIN_NAME}」${GITHUB_REF_NAME} 提供開始"
        if [ -f "${ANNOUNCE_DIR}/${GITHUB_REF_NAME}.ja.txt" ]; then
            JA_TITLE="${JA_TITLE}｜$(head -n 1 "${ANNOUNCE_DIR}/${GITHUB_REF_NAME}.ja.txt")"
        fi
        JA_CONTENT="<p>${PLUGIN_NAME} ${VERSION} をリリースしました。主な変更点は以下の通りです。</p>${JA_NOTES_HTML}<p>開発者向けの詳細は<a href=\"${RELEASE_URL}\">GitHubのリリースノート</a>をご覧ください。</p><p>製品情報: <a href=\"https://www.firstelement.co.jp/products/fe-csv-import-export-plugin/\">FE CSV Import &amp; Export – シンプル＆直感的なCSV管理プラグイン for WordPress</a></p>"
        JA_ACTION="created"
        if [ -n "${WP_UPDATE_JA_POST_ID:-}" ]; then
            JA_ACTION="updated"
        fi
        JA_POST_ID="$(save_draft "${JA_TITLE}" "${JA_CONTENT}" "ja" "null" "${WP_JA_CATEGORY_ID:-}" "${WP_UPDATE_JA_POST_ID:-}" | jq -r '.id // empty')"
        echo "Japanese draft ${JA_ACTION}: id=${JA_POST_ID:-unknown}"
    fi
fi

if [ "${TARGET_LANG}" = "ja" ]; then
    exit 0
fi

if ! EN_NOTES_MD="$(read_announcement_body en)"; then
    exit 0
fi
EN_NOTES_HTML="$(md_to_html "${EN_NOTES_MD}")"
EN_TITLE="${PLUGIN_NAME} ${GITHUB_REF_NAME} Released"
EN_TITLE_FILE="${ANNOUNCE_DIR}/${GITHUB_REF_NAME}.en.txt"
if [ -f "${EN_TITLE_FILE}" ]; then
    EN_TITLE="${EN_TITLE} | $(head -n 1 "${EN_TITLE_FILE}")"
fi
EN_CONTENT="<p>${PLUGIN_NAME} ${VERSION} is now available. Highlights:</p>${EN_NOTES_HTML}<p>See the <a href=\"${RELEASE_URL}\">GitHub release notes</a> for developer-focused details.</p><p>Product Information: <a href=\"https://www.firstelement.co.jp/en/products/fe-csv-import-export-plugin/\">FE CSV Import &amp; Export – Simple yet powerful CSV management plugin for WordPress</a></p>"

TRANSLATIONS="null"
if [ -n "${JA_POST_ID}" ]; then
    TRANSLATIONS="{\"ja\": ${JA_POST_ID}}"
fi
EN_ACTION="created"
if [ -n "${WP_UPDATE_EN_POST_ID:-}" ]; then
    EN_ACTION="updated"
fi
EN_POST_ID="$(save_draft "${EN_TITLE}" "${EN_CONTENT}" "en" "${TRANSLATIONS}" "${WP_EN_CATEGORY_ID:-}" "${WP_UPDATE_EN_POST_ID:-}" | jq -r '.id // empty')"
echo "English draft ${EN_ACTION}: id=${EN_POST_ID:-unknown}"

if [ -n "${JA_POST_ID}" ] && [ -z "${WP_UPDATE_EN_POST_ID:-}" ]; then
    echo "JA/EN posts were linked via the translations field (Polylang Pro required; link manually otherwise)."
fi
