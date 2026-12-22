.DEFAULT_GOAL := help
.PHONY: cs-check cs-fix serve crawl test

help:
	@echo "Available targets:"
	@echo "  cs-check  Check PHP formatting"
	@echo "  cs-fix    Apply PHP formatting"
	@echo "  serve     Start the local PHP server"
	@echo "  crawl     Run a crawl (pass arguments with ARGS=...)"
	@echo "  test      Run the PHPUnit test suite"

cs-check:
	composer cs:check

cs-fix:
	composer cs:fix

serve:
	php -S 127.0.0.1:8000 -t public

crawl:
	php bin/console app:crawl $(ARGS)

test:
	php bin/phpunit
