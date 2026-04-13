#!/usr/bin/env bash
set -euo pipefail

PROJECT_NAME="${1:-}"
if [[ -z "$PROJECT_NAME" ]]; then
	echo "Usage: ./scripts/new-project.sh <project-name>"
	echo "Example: ./scripts/new-project.sh my-client-site"
	exit 1
fi

if [[ ! "$PROJECT_NAME" =~ ^[a-z0-9-]+$ ]]; then
	echo "Error: Project name may only contain lowercase letters, numbers, and hyphens."
	exit 1
fi

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(dirname "$SCRIPT_DIR")"
PROJECT_DIR="$ROOT_DIR/projects/$PROJECT_NAME"
TEMPLATES_DIR="$ROOT_DIR/templates"

if [[ -d "$PROJECT_DIR" ]]; then
	echo "Error: Project '$PROJECT_NAME' already exists at $PROJECT_DIR"
	exit 1
fi

echo ""
echo "🚀  Creating WordPress project: $PROJECT_NAME"
echo "────────────────────────────────────────────"

mkdir -p "$PROJECT_DIR/wp-content/themes"
mkdir -p "$PROJECT_DIR/wp-content/plugins"
mkdir -p "$PROJECT_DIR/wp-content/uploads"
echo "✓  Directories created"

sed "s/{{PROJECT_NAME}}/$PROJECT_NAME/g" \
	"$TEMPLATES_DIR/docker-compose.yml.tpl" >"$PROJECT_DIR/docker-compose.yml"

sed "s/{{PROJECT_NAME}}/$PROJECT_NAME/g" \
	"$TEMPLATES_DIR/.env.tpl" >"$PROJECT_DIR/.env"

sed "s/{{PROJECT_NAME}}/$PROJECT_NAME/g" \
	"$TEMPLATES_DIR/nginx.conf.tpl" >"$PROJECT_DIR/nginx.conf"

cat >"$PROJECT_DIR/.gitignore" <<EOF
.env
wp-content/uploads/
EOF

echo "✓  Config files generated"

HOSTS_ENTRY="127.0.0.1  $PROJECT_NAME.local"
if grep -qF "$PROJECT_NAME.local" /etc/hosts; then
	echo "✓  /etc/hosts entry already exists"
else
	echo "$HOSTS_ENTRY" | sudo tee -a /etc/hosts >/dev/null
	echo "✓  Added $PROJECT_NAME.local to /etc/hosts"
fi

if ! docker network inspect wp-network >/dev/null 2>&1; then
	docker network create wp-network
	echo "✓  Created Docker network: wp-network"
else
	echo "✓  Docker network wp-network already exists"
fi

echo ""
echo "⏳  Starting containers (this may take a minute on first run)..."
cd "$PROJECT_DIR"
docker compose up -d

echo "⏳  Waiting for WordPress to be ready..."
MAX_WAIT=90
ELAPSED=0
until docker compose exec -T wordpress php -r "echo 'ok';" >/dev/null 2>&1; do
	sleep 3
	ELAPSED=$((ELAPSED + 3))
	if [[ $ELAPSED -ge $MAX_WAIT ]]; then
		echo "⚠️   WordPress container did not become ready in ${MAX_WAIT}s. Check logs:"
		echo "     cd projects/$PROJECT_NAME && docker compose logs wordpress"
		break
	fi
done

echo "✓  Setting correct file permissions..."
docker compose exec -T -u root wordpress chown -R www-data:www-data /var/www/html/wp-content >/dev/null 2>&1

echo ""
echo "────────────────────────────────────────────"
echo "✅  Project ready!"
echo ""
echo "   Site URL   : http://$PROJECT_NAME.local"
echo "   WP Admin   : http://$PROJECT_NAME.local/wp-admin"
echo "   Mailhog    : http://localhost:8025"
echo "   phpMyAdmin : http://localhost:8181"
echo ""
echo "   DB Host    : ${PROJECT_NAME}_db"
echo "   DB Name    : ${PROJECT_NAME}_db"
echo "   DB User    : wp_user"
echo "   DB Pass    : wp_password_local"
echo ""
echo "   WP-CLI     : cd projects/$PROJECT_NAME && docker compose --profile cli run --rm wpcli wp <command>"
echo "────────────────────────────────────────────"
