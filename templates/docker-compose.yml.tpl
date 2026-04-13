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
      - ./wp-content:/var/www/html/wp-content
      - ./nginx.conf:/etc/nginx/conf.d/default.conf:ro
    networks:
      - wp-network
    labels:
      - "traefik.enable=true"
      - "traefik.http.routers.{{PROJECT_NAME}}.rule=Host(`{{PROJECT_NAME}}.local`)"
      - "traefik.http.routers.{{PROJECT_NAME}}.entrypoints=web"
      - "traefik.http.services.{{PROJECT_NAME}}.loadbalancer.server.port=80"

  wordpress:
    image: wordpress:fpm
    container_name: {{PROJECT_NAME}}_wordpress
    restart: unless-stopped
    depends_on:
      db:
        condition: service_healthy
    environment:
      WORDPRESS_DB_HOST: {{PROJECT_NAME}}_db:3306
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
      WORDPRESS_DB_HOST: {{PROJECT_NAME}}_db:3306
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