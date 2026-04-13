# Project_WP — Multi-Site Local WordPress Development Platform

> **For the implementing agent:** This document is your single source of truth. Read it fully before writing a single file. Every architectural decision, folder name, service name, port, and script behaviour described here is intentional. Do not deviate unless a section explicitly says "adjust as needed."

---

## 1. Project Overview

**Goal:** Build a local WordPress development platform that allows a developer to spin up any number of isolated, fully functional WordPress sites on their machine using Docker. Each site must be completely independent (its own database, its own files, its own domain) but share a common reverse proxy and supporting services.

**What "done" looks like:**
- Running `./new-project.sh my-site` creates a new WordPress site accessible at `http://my-site.local` within 60 seconds.
- Multiple projects can run simultaneously without port conflicts.
- Each project's `wp-content/` folder is bind-mounted so theme and plugin files can be edited directly from the host machine (no need to enter containers).
- A free, importable WordPress starter template system is available out of the box via WP-CLI.
- Shared tooling (mail catcher, DB admin UI, Traefik dashboard) is always available regardless of which projects are running.
- Stopping a project with `docker compose down` preserves all its data in named volumes.

**Tech stack:**
- Docker + Docker Compose v2
- Traefik v3 (reverse proxy + automatic local routing)
- WordPress (official image, PHP 8.3 FPM variant)
- Nginx (serves WordPress via FastCGI pass to PHP-FPM)
- MySQL 8.0 (one instance per project)
- Mailhog (shared, catches all outbound email from all projects)
- phpMyAdmin (shared, connect to any project DB on demand)
- WP-CLI (per-project, for scriptable theme/plugin installation)
- Bash (scaffold script and Makefile helpers)

---

## 2. Architecture

### 2.1 Two-tier structure

```
TIER 1 — Infrastructure (always running)
  Traefik        → routes browser requests by hostname to correct project
  Mailhog        → catches SMTP from all WordPress containers
  phpMyAdmin     → connects to any project's MySQL on demand

TIER 2 — Per-project stacks (started/stopped individually)
  Nginx          → serves HTTP, proxies PHP to WordPress FPM container
  WordPress FPM  → PHP-FPM process, connects to its own MySQL
  MySQL          → database, data stored in a named Docker volume
  WP-CLI         → one-off container for CLI commands
```

### 2.2 Networking

All containers (infrastructure and projects) join a single external Docker bridge network named `wp-network`. This is created once manually before anything is started. Traefik watches the Docker socket and automatically discovers containers that have the correct labels, then routes HTTP traffic to them by hostname. Projects never expose ports directly to the host — all HTTP goes through Traefik on port 80.

```
Browser → :80 on host → Traefik container → Nginx container (project) → WordPress FPM container
```

The developer's `/etc/hosts` file is updated automatically by the scaffold script with an entry like `127.0.0.1  my-site.local` so the browser resolves the local domain correctly.

### 2.3 Volume strategy

Each project uses two named Docker volumes:

| Volume | Purpose |
|--------|---------|
| `{project}_wp_data` | Full WordPress installation (core files, uploads, etc.) |
| `{project}_db_data` | MySQL data directory |

Additionally, `wp-content/` is bind-mounted from the host filesystem to `{project}/wp-content/` so the developer can edit themes and plugins without entering containers. The named volume and bind mount overlap intentionally: Docker resolves this by giving the bind mount priority for `wp-content/`, while the named volume holds the rest of the WordPress core.

---

## 3. Folder Structure

The agent must create the following structure exactly. Do not add extra nesting or rename top-level folders.

```
wp-dev/
│
├── infrastructure/
│   └── docker-compose.yml          # Traefik, Mailhog, phpMyAdmin
│
├── projects/                       # One subfolder per WordPress site (created by script)
│   └── .gitkeep
│
├── templates/
│   ├── docker-compose.yml.tpl      # Per-project compose template
│   ├── .env.tpl                    # Per-project env template
│   └── nginx.conf.tpl              # Nginx config template
│
├── scripts/
│   ├── new-project.sh              # Creates a new site
│   ├── delete-project.sh           # Destroys a site and its volumes
│   ├── list-projects.sh            # Lists all projects and their status
│   └── install-theme.sh            # Installs a starter template into a project
│
├── Makefile                        # Friendly aliases for all scripts
├── README.md                       # Human-facing quick-start guide
└── Project_WP.md                   # This file — agent context document
```

---

## 4. File Specifications

Implement every file below exactly as specified. Where a file contains `{{VARIABLE}}` placeholders, the scaffold script replaces them at project creation time using `sed`.

---

### 4.1 `infrastructure/docker-compose.yml`

```yaml
version: "3.9"

networks:
  wp-network:
    external: true

services:

  traefik:
    image: traefik:latest
    container_name: wp_traefik
    restart: unless-stopped
    command:
      - "--log.level=INFO"
      - "--providers.docker=true"
      - "--providers.docker.network=wp-network"
      - "--providers.docker.exposedbydefault=false"
      - "--entrypoints.web.address=:80"
      - "--api.dashboard=true"
      - "--api.insecure=true"
    ports:
      - "80:80"
      - "8080:8080"
    volumes:
      - /var/run/docker.sock:/var/run/docker.sock:ro
    networks:
      - wp-network

  mailhog:
    image: mailhog/mailhog:latest
    container_name: wp_mailhog
    restart: unless-stopped
    ports:
      - "8025:8025"
    networks:
      - wp-network

  phpmyadmin:
    image: phpmyadmin/phpmyadmin:latest
    container_name: wp_phpmyadmin
    restart: unless-stopped
    environment:
      PMA_ARBITRARY: 1
      PMA_PORT: 3306
    ports:
      - "8181:80"
    networks:
      - wp-network
```

**Notes for agent:**
- `PMA_ARBITRARY: 1` allows phpMyAdmin to connect to any hostname — the developer types the project's DB container name (e.g. `site-one_db_1`) and credentials to connect.
- Do not change port 80 or 8080. Traefik dashboard is intentionally insecure — this is a local dev tool only.
- Mailhog SMTP port 1025 is exposed only inside `wp-network`. WordPress containers use it internally.

---

### 4.2 `templates/docker-compose.yml.tpl`

```yaml
version: "3.9"

networks:
  wp-network:
    external: true

volumes:
  wp_data:
    name: {{PROJECT_NAME}}_wp_data
  db_data:
    name: {{PROJECT_NAME}}_db_data

services:

  nginx:
    image: nginx:1.25-alpine
    container_name: {{PROJECT_NAME}}_nginx
    restart: unless-stopped
    depends_on:
      - wordpress
    volumes:
      - wp_data:/var/www/html
      - ./nginx.conf:/etc/nginx/conf.d/default.conf:ro
    networks:
      - wp-network
    labels:
      - "traefik.enable=true"
      - "traefik.http.routers.{{PROJECT_NAME}}.rule=Host(`{{PROJECT_NAME}}.local`)"
      - "traefik.http.routers.{{PROJECT_NAME}}.entrypoints=web"
      - "traefik.http.services.{{PROJECT_NAME}}.loadbalancer.server.port=80"

  wordpress:
    image: wordpress:6.5-php8.3-fpm
    container_name: {{PROJECT_NAME}}_wordpress
    restart: unless-stopped
    depends_on:
      db:
        condition: service_healthy
    environment:
      WORDPRESS_DB_HOST: db:3306
      WORDPRESS_DB_NAME: ${DB_NAME}
      WORDPRESS_DB_USER: ${DB_USER}
      WORDPRESS_DB_PASSWORD: ${DB_PASSWORD}
      WORDPRESS_TABLE_PREFIX: wp_
      WORDPRESS_DEBUG: 1
      SMTP_HOST: wp_mailhog
      SMTP_PORT: 1025
    volumes:
      - wp_data:/var/www/html
      - ./wp-content:/var/www/html/wp-content
    networks:
      - wp-network

  db:
    image: mysql:8.0
    container_name: {{PROJECT_NAME}}_db
    restart: unless-stopped
    environment:
      MYSQL_DATABASE: ${DB_NAME}
      MYSQL_USER: ${DB_USER}
      MYSQL_PASSWORD: ${DB_PASSWORD}
      MYSQL_ROOT_PASSWORD: ${DB_ROOT_PASSWORD}
    volumes:
      - db_data:/var/lib/mysql
    networks:
      - wp-network
    healthcheck:
      test: ["CMD", "mysqladmin", "ping", "-h", "localhost", "-u", "root", "-p${DB_ROOT_PASSWORD}"]
      interval: 5s
      timeout: 5s
      retries: 10

  wpcli:
    image: wordpress:cli-php8.3
    container_name: {{PROJECT_NAME}}_wpcli
    user: "33:33"
    depends_on:
      db:
        condition: service_healthy
    environment:
      WORDPRESS_DB_HOST: db:3306
      WORDPRESS_DB_NAME: ${DB_NAME}
      WORDPRESS_DB_USER: ${DB_USER}
      WORDPRESS_DB_PASSWORD: ${DB_PASSWORD}
    volumes:
      - wp_data:/var/www/html
      - ./wp-content:/var/www/html/wp-content
    networks:
      - wp-network
    profiles:
      - cli
```

**Notes for agent:**
- The `wpcli` service uses the `cli` profile so it does not start automatically with `docker compose up`. It is invoked on demand with `docker compose --profile cli run --rm wpcli wp <command>`.
- The `db` healthcheck ensures WordPress never tries to connect before MySQL is ready. This is important — without it, the WordPress container will crash-loop on first start.
- `./wp-content` bind mount overlays the named volume. The developer edits themes and plugins here directly.
- `WORDPRESS_DEBUG: 1` enables WP_DEBUG for local development. The agent must not ship a production config.

---

### 4.3 `templates/.env.tpl`

```dotenv
# Project identity
PROJECT_NAME={{PROJECT_NAME}}

# Database credentials
DB_NAME={{PROJECT_NAME}}_db
DB_USER=wp_user
DB_PASSWORD=wp_password_local
DB_ROOT_PASSWORD=root_password_local
```

**Notes for agent:** These credentials are intentionally weak — this is local development only. The `.env` file is never committed to git (add it to `.gitignore` in each project). The scaffold script generates this file per project, substituting `{{PROJECT_NAME}}`.

---

### 4.4 `templates/nginx.conf.tpl`

```nginx
server {
    listen 80;
    server_name {{PROJECT_NAME}}.local;
    root /var/www/html;
    index index.php index.html;

    client_max_body_size 64M;

    location / {
        try_files $uri $uri/ /index.php?$args;
    }

    location ~ \.php$ {
        fastcgi_pass wordpress:9000;
        fastcgi_index index.php;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_param PATH_INFO $fastcgi_path_info;
        fastcgi_read_timeout 300;
    }

    location ~* \.(js|css|png|jpg|jpeg|gif|ico|svg|woff|woff2|ttf|eot)$ {
        expires max;
        log_not_found off;
    }

    location ~ /\.ht {
        deny all;
    }
}
```

---

### 4.5 `scripts/new-project.sh`

```bash
#!/usr/bin/env bash
set -euo pipefail

# ─── Input validation ───────────────────────────────────────────────────────
PROJECT_NAME="${1:-}"
if [[ -z "$PROJECT_NAME" ]]; then
  echo "Usage: ./scripts/new-project.sh <project-name>"
  echo "Example: ./scripts/new-project.sh my-client-site"
  exit 1
fi

# Only allow lowercase letters, numbers, hyphens
if [[ ! "$PROJECT_NAME" =~ ^[a-z0-9-]+$ ]]; then
  echo "Error: Project name may only contain lowercase letters, numbers, and hyphens."
  exit 1
fi

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(dirname "$SCRIPT_DIR")"
PROJECT_DIR="$ROOT_DIR/projects/$PROJECT_NAME"
TEMPLATES_DIR="$ROOT_DIR/templates"

# ─── Guard: project already exists ──────────────────────────────────────────
if [[ -d "$PROJECT_DIR" ]]; then
  echo "Error: Project '$PROJECT_NAME' already exists at $PROJECT_DIR"
  exit 1
fi

echo ""
echo "🚀  Creating WordPress project: $PROJECT_NAME"
echo "────────────────────────────────────────────"

# ─── Create directory structure ─────────────────────────────────────────────
mkdir -p "$PROJECT_DIR/wp-content/themes"
mkdir -p "$PROJECT_DIR/wp-content/plugins"
mkdir -p "$PROJECT_DIR/wp-content/uploads"
echo "✓  Directories created"

# ─── Copy and populate templates ────────────────────────────────────────────
sed "s/{{PROJECT_NAME}}/$PROJECT_NAME/g" \
  "$TEMPLATES_DIR/docker-compose.yml.tpl" > "$PROJECT_DIR/docker-compose.yml"

sed "s/{{PROJECT_NAME}}/$PROJECT_NAME/g" \
  "$TEMPLATES_DIR/.env.tpl" > "$PROJECT_DIR/.env"

sed "s/{{PROJECT_NAME}}/$PROJECT_NAME/g" \
  "$TEMPLATES_DIR/nginx.conf.tpl" > "$PROJECT_DIR/nginx.conf"

# Add .gitignore inside project
cat > "$PROJECT_DIR/.gitignore" <<EOF
.env
wp-content/uploads/
EOF

echo "✓  Config files generated"

# ─── Add /etc/hosts entry ───────────────────────────────────────────────────
HOSTS_ENTRY="127.0.0.1  $PROJECT_NAME.local"
if grep -qF "$PROJECT_NAME.local" /etc/hosts; then
  echo "✓  /etc/hosts entry already exists"
else
  echo "$HOSTS_ENTRY" | sudo tee -a /etc/hosts > /dev/null
  echo "✓  Added $PROJECT_NAME.local to /etc/hosts"
fi

# ─── Ensure wp-network exists ───────────────────────────────────────────────
if ! docker network inspect wp-network > /dev/null 2>&1; then
  docker network create wp-network
  echo "✓  Created Docker network: wp-network"
else
  echo "✓  Docker network wp-network already exists"
fi

# ─── Start the project stack ────────────────────────────────────────────────
echo ""
echo "⏳  Starting containers (this may take a minute on first run)..."
cd "$PROJECT_DIR"
docker compose up -d

# ─── Wait for WordPress to become available ─────────────────────────────────
echo "⏳  Waiting for WordPress to be ready..."
MAX_WAIT=90
ELAPSED=0
until docker compose exec -T wordpress php -r "echo 'ok';" > /dev/null 2>&1; do
  sleep 3
  ELAPSED=$((ELAPSED + 3))
  if [[ $ELAPSED -ge $MAX_WAIT ]]; then
    echo "⚠️   WordPress container did not become ready in ${MAX_WAIT}s. Check logs:"
    echo "     cd projects/$PROJECT_NAME && docker compose logs wordpress"
    break
  fi
done

echo ""
echo "✓  Setting correct file permissions..."
docker compose exec -T -u root wordpress chown -R www-data:www-data /var/www/html/wp-content > /dev/null 2>&1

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
```

---

### 4.6 `scripts/delete-project.sh`

```bash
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

cd "$ROOT_DIR"
rm -rf "$PROJECT_DIR"

# Remove /etc/hosts entry
sudo sed -i.bak "/$PROJECT_NAME.local/d" /etc/hosts
echo "✓  Removed /etc/hosts entry"

echo "✅  Project '$PROJECT_NAME' deleted."
```

---

### 4.7 `scripts/list-projects.sh`

```bash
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
```

---

### 4.8 `scripts/install-theme.sh`

This script installs a free starter theme into an existing project using WP-CLI. It supports four pre-vetted free themes.

```bash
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
  usage; exit 1
fi

if [[ ! " ${VALID_THEMES[*]} " =~ " ${THEME} " ]]; then
  echo "Error: Unknown theme '$THEME'."
  usage; exit 1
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
```

---

### 4.9 `Makefile`

```makefile
.PHONY: help infra-up infra-down new delete list install-theme

help:
	@echo ""
	@echo "WordPress Docker Dev Platform"
	@echo "────────────────────────────────────────────"
	@echo "  make infra-up                    Start shared infrastructure"
	@echo "  make infra-down                  Stop shared infrastructure"
	@echo "  make new NAME=my-site            Create a new WordPress project"
	@echo "  make delete NAME=my-site         Delete a project and its data"
	@echo "  make list                        List all projects and status"
	@echo "  make install-theme NAME=my-site THEME=astra"
	@echo ""

infra-up:
	cd infrastructure && docker compose up -d

infra-down:
	cd infrastructure && docker compose down

new:
	@[ "$(NAME)" ] || (echo "Error: NAME is required. Usage: make new NAME=my-site"; exit 1)
	./scripts/new-project.sh $(NAME)

delete:
	@[ "$(NAME)" ] || (echo "Error: NAME is required. Usage: make delete NAME=my-site"; exit 1)
	./scripts/delete-project.sh $(NAME)

list:
	./scripts/list-projects.sh

install-theme:
	@[ "$(NAME)" ] || (echo "Error: NAME is required."; exit 1)
	./scripts/install-theme.sh $(NAME) $(THEME)
```

---

### 4.10 `README.md`

```markdown
# WP Dev Platform

Local multi-site WordPress development powered by Docker.

## Prerequisites

- Docker Desktop (Mac/Windows) or Docker Engine + Compose plugin (Linux)
- `sudo` access (for editing /etc/hosts)
- Port 80 must be free on your machine

## First-time setup

```bash
# 1. Clone / download this repository
# 2. Create the shared Docker network (once only)
docker network create wp-network

# 3. Start shared infrastructure
make infra-up
```

You now have:
- **Traefik dashboard** → http://localhost:8080
- **Mailhog** (email catcher) → http://localhost:8025
- **phpMyAdmin** → http://localhost:8181

## Create a new project

```bash
make new NAME=my-client-site
```

Visit http://my-client-site.local and complete the WordPress installer.

## Install a starter theme

```bash
make install-theme NAME=my-client-site THEME=astra
```

Then go to WP Admin → Astra Sites → pick any free design → Import.

## Manage projects

```bash
make list                           # See all projects and their status
make delete NAME=my-client-site     # Permanently delete a project
```

## WP-CLI usage

```bash
cd projects/my-client-site
docker compose --profile cli run --rm wpcli wp plugin list
docker compose --profile cli run --rm wpcli wp user create bob bob@example.com --role=editor
```

## Stop / start individual projects

```bash
cd projects/my-client-site
docker compose down     # Stop (data preserved)
docker compose up -d    # Start again
```
```

---

## 5. Implementation Order

The agent must implement files in this exact order. Each step depends on the previous being complete.

```
Step 1 — Repository scaffolding
  Create the top-level folder structure (all folders, .gitkeep files).
  Create .gitignore at root: ignore projects/*/.env and projects/*/wp-content/uploads.

Step 2 — Templates
  Write templates/docker-compose.yml.tpl
  Write templates/.env.tpl
  Write templates/nginx.conf.tpl

Step 3 — Infrastructure compose file
  Write infrastructure/docker-compose.yml

Step 4 — Scripts
  Write scripts/new-project.sh        → chmod +x
  Write scripts/delete-project.sh     → chmod +x
  Write scripts/list-projects.sh      → chmod +x
  Write scripts/install-theme.sh      → chmod +x

Step 5 — Makefile and README
  Write Makefile (at repo root)
  Write README.md (at repo root)

Step 6 — Verification
  Run: docker network create wp-network
  Run: make infra-up
  Confirm Traefik dashboard accessible at http://localhost:8080
  Run: make new NAME=test-site
  Confirm http://test-site.local loads the WordPress installer
  Run: make install-theme NAME=test-site THEME=astra
  Confirm WP Admin shows the Astra Sites importer
  Run: make list
  Confirm test-site appears as "running"
  Run: make delete NAME=test-site
  Confirm project folder removed and http://test-site.local no longer resolves
```

---

## 6. Free Template Sources (Reference)

The following free theme options are pre-wired into `install-theme.sh`. All are GPL-licensed and freely available from the WordPress.org repository.

| Theme | Slug | Companion Plugin | Why Use It |
|-------|------|-----------------|------------|
| **Astra** | `astra` | `astra-sites` | 200+ full-page starter designs, one-click import, most popular free theme |
| **GeneratePress** | `generatepress` | none needed | Ultra-lightweight, perfect base for custom builds |
| **Kadence** | `kadence` | `kadence-starter-templates` | Block-first, strong free starter kit library |
| **Twenty Twenty-Four** | `twentytwentyfour` | none needed | WordPress official FSE theme, editor-native, zero dependencies |

**How to import a starter template (Astra example):**
1. Complete WordPress setup at `http://my-site.local`
2. Run `make install-theme NAME=my-site THEME=astra`
3. In WP Admin, go to **Appearance → Starter Templates**
4. Filter by "Free", choose a design, click **Import Complete Site**
5. Done — fully styled site in under 2 minutes

**Additional free template sources (manual install):**
- WordPress.org theme directory: https://wordpress.org/themes/ (all GPL, use WP Admin search)
- Ollie theme: https://olliewp.com (modern FSE, free)
- WordPress default themes: twentytwentytwo, twentytwentythree, twentytwentyfour (all pre-installed)

---

## 7. Common WP-CLI Commands Reference

Once a project is running, the agent or developer can use these WP-CLI commands. All are run from inside the project directory:

```bash
# Alias for readability:
WP="docker compose --profile cli run --rm wpcli wp"

# Core WordPress setup (if skipping the browser installer)
$WP core install \
  --url="http://my-site.local" \
  --title="My Site" \
  --admin_user=admin \
  --admin_password=admin \
  --admin_email=dev@local.test

# Theme management
$WP theme install astra --activate
$WP theme list

# Plugin management
$WP plugin install contact-form-7 --activate
$WP plugin install wordpress-seo --activate
$WP plugin list

# User management
$WP user create editor editor@local.test --role=editor --user_pass=pass123

# Database operations
$WP db export backup.sql
$WP db import backup.sql
$WP search-replace 'http://old-domain.com' 'http://my-site.local'

# Cache management
$WP cache flush
$WP transient delete --all
```

---

## 8. Ports and Service URLs

| Service | URL | Notes |
|---------|-----|-------|
| Any WordPress site | `http://{project-name}.local` | Via Traefik, no port needed |
| Traefik dashboard | http://localhost:8080 | Shows all routed services |
| Mailhog web UI | http://localhost:8025 | All WP emails arrive here |
| phpMyAdmin | http://localhost:8181 | Enter DB container name + credentials |

**phpMyAdmin connection for a project named `my-site`:**
- Server: `my-site_db`
- Username: `wp_user`
- Password: `wp_password_local`

---

## 9. Troubleshooting Guide (For Agent Reference)

| Problem | Likely Cause | Fix |
|---------|-------------|-----|
| Site not loading at `.local` | `/etc/hosts` entry missing | Manually add `127.0.0.1 project-name.local` |
| Port 80 already in use | Another service (Apache, another nginx) on host | Stop the conflicting service before running `make infra-up` |
| WordPress crash-loops on start | DB not ready before WP started | The healthcheck handles this; wait 30s and check `docker compose logs db` |
| `wp-content` changes not reflected | Bind mount not working | Confirm `./wp-content` exists in project directory; restart the stack |
| WP-CLI exits immediately | Profile not specified | Always use `--profile cli` when running the `wpcli` service |
| phpMyAdmin can't connect | Wrong server name | Use the container name exactly: `{project-name}_db` |
| Traefik shows no routes | Container labels missing or Traefik not on `wp-network` | Confirm both the project and infrastructure containers are on `wp-network` |

---

## 10. Key Constraints and Rules

The agent must respect these constraints throughout implementation:

1. **Never hardcode a project name** anywhere outside of a template or generated file.
2. **All scripts must be POSIX-compatible bash** — no zsh-specific syntax.
3. **Never expose MySQL ports to the host** — DB access is via phpMyAdmin only.
4. **The `wpcli` service must always use the `cli` profile** so it doesn't auto-start.
5. **Named volumes must include the project name as a prefix** to avoid collisions when multiple projects exist.
6. **The `/etc/hosts` edit requires sudo** — the script must prompt rather than silently failing.
7. **Project names are restricted to `[a-z0-9-]+`** — enforce this in the script with a regex check.
8. **All `docker compose` commands use Compose v2 syntax** (`docker compose`, not `docker-compose`).
9. **The `wp-network` external network must exist before any compose file is started** — the script checks and creates it automatically.
10. **Data is never deleted without explicit confirmation** — the delete script must require the user to type the project name.

---

*End of Project_WP.md — Agent has all context needed to begin implementation at Step 1 of Section 5.*
