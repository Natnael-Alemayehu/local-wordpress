.PHONY: help infra-up infra-down new delete list install-theme start stop

help:
	@echo ""
	@echo "WordPress Docker Dev Platform"
	@echo "────────────────────────────────────────────"
	@echo "  make infra-up                    Start shared infrastructure"
	@echo "  make infra-down                  Stop shared infrastructure"
	@echo "  make new NAME=my-site            Create a new WordPress project"
	@echo "  make delete NAME=my-site         Delete a project and its data"
	@echo " make list List all projects and status"
	@echo " make install-theme NAME=my-site THEME=astra"
	@echo " make start NAME=my-site Start a project"
	@echo " make stop NAME=my-site Stop a project"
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

start:
	@[ "$(NAME)" ] || (echo "Error: NAME is required. Usage: make start NAME=my-site"; exit 1)
	@if [ ! -d "projects/$(NAME)" ]; then echo "Error: Project '$(NAME)' not found."; exit 1; fi
	cd projects/$(NAME) && docker compose up -d

stop:
	@[ "$(NAME)" ] || (echo "Error: NAME is required. Usage: make stop NAME=my-site"; exit 1)
	@if [ ! -d "projects/$(NAME)" ]; then echo "Error: Project '$(NAME)' not found."; exit 1; fi
	cd projects/$(NAME) && docker compose down