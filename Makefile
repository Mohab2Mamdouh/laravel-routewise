# Work on the package without PHP on the host: every target runs in the official Composer image.
DOCKER = docker run --rm --user $$(id -u):$$(id -g) -e COMPOSER_HOME=/tmp/composer -v "$(CURDIR)":/app -w /app composer:2

.PHONY: install update test lint audit check

install:
	$(DOCKER) composer install --no-interaction --no-progress

update:
	$(DOCKER) composer update --no-interaction --no-progress

test:
	$(DOCKER) vendor/bin/phpunit

# The same syntax check CI runs.
lint:
	$(DOCKER) sh -c "find src tests config -name '*.php' -print0 | xargs -0 -n1 -P4 php -l > /dev/null"

audit:
	$(DOCKER) composer audit

check: lint test audit
