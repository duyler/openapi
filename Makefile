.PHONY: tests
tests:
	docker-compose run --rm php vendor/bin/phpunit

.PHONY: test-structure
test-structure:
	docker-compose run --rm php sh bin/test-structure.sh

.PHONY: suite-update
suite-update:
	docker-compose run --rm php sh bin/fetch-json-schema-suite.sh $(COMMIT)

.PHONY: infection
infection:
	docker-compose run --rm php php -d memory_limit=512M vendor/bin/infection

.PHONY: psalm
psalm:
	docker-compose run --rm php vendor/bin/psalm  --no-cache --threads=1

.PHONY: cs-fix
cs-fix:
	docker-compose run --rm php vendor/bin/php-cs-fixer fix

.PHONY: rector
rector:
	docker-compose run --rm php vendor/bin/rector

.PHONY: shell
shell:
	docker-compose run --rm php /bin/bash

.PHONY: coverage
coverage:
	docker-compose run --rm php vendor/bin/phpunit --coverage-html=coverage --coverage-text

.PHONY: update
update:
	docker-compose run --rm php composer update

.PHONY: build
build:
	docker-compose build
	docker-compose run --rm php composer install

