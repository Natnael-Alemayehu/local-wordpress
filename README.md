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