#!/usr/bin/env bash
set -euo pipefail

PROJECT_NAME="${1:-}"
THEME="${2:-astra}"

VALID_THEMES=("astra" "generatepress" "kadence" "twentytwentyfour")

usage() {
	echo "Usage: ./scripts/install-theme.sh <project-name> [theme]"
	echo ""
	echo "Available themes:"
	echo "  astra             — Astra + Starter Templates plugin (200+ free designs)"
	echo "  generatepress     — GeneratePress lightweight base theme"
	echo "  kadence           — Kadence + Kadence Starter Templates"
	echo "  twentytwentyfour  — WordPress default block theme (FSE)"
	echo ""
	echo "Example: ./scripts/install-theme.sh my-site astra"
}

if [[ -z "$PROJECT_NAME" ]]; then
	usage
	exit 1
fi

if [[ ! " ${VALID_THEMES[*]} " =~ " ${THEME} " ]]; then
	echo "Error: Unknown theme '$THEME'."
	usage
	exit 1
fi

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(dirname "$SCRIPT_DIR")"
PROJECT_DIR="$ROOT_DIR/projects/$PROJECT_NAME"

if [[ ! -d "$PROJECT_DIR" ]]; then
	echo "Error: Project '$PROJECT_NAME' not found."
	exit 1
fi

WP="docker compose --profile cli run --rm wpcli wp"

cd "$PROJECT_DIR"

echo ""
echo "🎨  Installing theme: $THEME → $PROJECT_NAME"

case "$THEME" in
astra)
	$WP theme install astra --activate
	$WP plugin install astra-sites --activate
	echo "✅  Astra installed. Visit http://$PROJECT_NAME.local/wp-admin/admin.php?page=astra-sites to import a starter site."
	;;
generatepress)
	$WP theme install generatepress --activate
	echo "✅  GeneratePress installed at http://$PROJECT_NAME.local/wp-admin"
	;;
kadence)
	$WP theme install kadence --activate
	$WP plugin install kadence-starter-templates --activate
	echo "✅  Kadence installed. Visit http://$PROJECT_NAME.local/wp-admin/admin.php?page=kadence-starter-templates"
	;;
twentytwentyfour)
	$WP theme install twentytwentyfour --activate
	echo "✅  Twenty Twenty-Four (FSE block theme) installed."
	;;
esac
