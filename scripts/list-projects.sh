#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(dirname "$SCRIPT_DIR")"
PROJECTS_DIR="$ROOT_DIR/projects"

echo ""
echo "WordPress Docker Projects"
echo "─────────────────────────────────────────────────"
printf "%-25s %-12s %s\n" "PROJECT" "STATUS" "URL"
echo "─────────────────────────────────────────────────"

for project_dir in "$PROJECTS_DIR"/*/; do
	project=$(basename "$project_dir")
	[[ "$project" == ".gitkeep" ]] && continue

	if docker ps --format '{{.Names}}' | grep -q "^${project}_nginx$"; then
		status="running"
	else
		status="stopped"
	fi

	printf "%-25s %-12s %s\n" "$project" "$status" "http://$project.local"
done

echo "─────────────────────────────────────────────────"
echo ""
