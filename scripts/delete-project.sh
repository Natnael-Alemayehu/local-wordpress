#!/usr/bin/env bash
set -euo pipefail

PROJECT_NAME="${1:-}"
if [[ -z "$PROJECT_NAME" ]]; then
	echo "Usage: ./scripts/delete-project.sh <project-name>"
	exit 1
fi

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(dirname "$SCRIPT_DIR")"
PROJECT_DIR="$ROOT_DIR/projects/$PROJECT_NAME"

if [[ ! -d "$PROJECT_DIR" ]]; then
	echo "Error: Project '$PROJECT_NAME' not found."
	exit 1
fi

echo ""
echo "⚠️   This will permanently delete the project and ALL its data."
echo "    Project : $PROJECT_NAME"
echo "    Path    : $PROJECT_DIR"
echo ""
read -r -p "Type the project name to confirm deletion: " CONFIRM

if [[ "$CONFIRM" != "$PROJECT_NAME" ]]; then
	echo "Aborted. Name did not match."
	exit 1
fi

cd "$PROJECT_DIR"
docker compose down -v --remove-orphans 2>/dev/null || true
docker volume rm "${PROJECT_NAME}_wp_data" 2>/dev/null || true
docker volume rm "${PROJECT_NAME}_db_data" 2>/dev/null || true

cd "$ROOT_DIR"
sudo rm -rf "$PROJECT_DIR"

if grep -qF "$PROJECT_NAME.local" /etc/hosts; then
	sudo sed -i "/^[[:space:]]*127\.0\.0\.1[[:space:]]\+$PROJECT_NAME\.local[[:space:]]*$/d" /etc/hosts
	echo "✓  Removed /etc/hosts entry"
else
	echo "✓  No /etc/hosts entry found to remove"
fi

echo "✅  Project '$PROJECT_NAME' deleted."
