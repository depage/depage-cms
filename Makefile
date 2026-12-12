RM = rm -rf
I18N = ~/Dev/depage-cms/lib/i18n.sh
PHP = $(shell which php)
VERSION = $(shell cat lib/Depage/version.txt)

# path of the deployment, the directory that holds public/, conf/ and logs/
WWWPATH = /var/www/depage-cms/

.PHONY: all min assets watch locale locale-php push pushdev pushlive doc clean tags run-taskrunner run-socketserver run-scheduler test

all: locale min

# run the phpunit suite (unit tests, no database needed)
test: vendor/bin/phpunit
	vendor/bin/phpunit --configuration Tests/PhpUnit.xml Tests/

vendor/bin/phpunit: composer.json
	composer install

# build javascript and css bundles from src/js and src/sass
# into public/assets/js and public/assets/css
min: assets

assets:
	bun run build

watch:
	bun run watch

locale:
	cd lib/ ; $(I18N)
	php lib/Cms/locale.php
	reload-php

tags:  $(wildcard lib/**/*.php)
	phpctags -R -C tags-cache

doc: Docs/html/de/index.html Docs/html/en/index.html

Docs/html/en/index.html: Docs/en/Doxyfile Docs/en/*.md Docs/en/DoxygenLayout.xml
	cd Docs ; git clone https://github.com/depage/depage-docu.git depage-docu || true
	mkdir -p Docs/html/en/
	( cat Docs/en/Doxyfile ; echo "PROJECT_NUMBER=$(VERSION)" ) | doxygen -
	cp -r Docs/de/images Docs/html/en/

Docs/html/de/index.html: Docs/de/Doxyfile Docs/de/*.md Docs/de/DoxygenLayout.xml
	cd Docs ; git clone https://github.com/depage/depage-docu.git depage-docu || true
	mkdir -p Docs/html/de/
	( cat Docs/de/Doxyfile ; echo "PROJECT_NUMBER=$(VERSION)" ) | doxygen -
	cp -r Docs/de/images Docs/html/de/

clean:
	$(RM) Docs/depage-docu/ Docs/html/
	$(RM) .phpunit.cache

run-taskrunner:
	cd $(WWWPATH) ; sudo -u _www $(PHP) -f lib/Tasks/TaskRunner.php -- --dp-path $(WWWPATH) --conf-url https://localhost/depage-cms/ --watch

run-socketserver:
	cd $(WWWPATH) ; sudo -u _www $(PHP) -f lib/WebSocket/Server.php -- --dp-path $(WWWPATH) --conf-url https://localhost/depage-cms/

run-scheduler:
	cd $(WWWPATH) ; sudo -u _www $(PHP) -f lib/Cms/Scheduler.php  -- --dp-path $(WWWPATH) --conf-url https://localhost/depage-cms/

push: pushlive

pushlive: all
	rsync \
	    --dry-run \
	    -k -r -v -c \
		-e "ssh -p 22" \
	    --delete \
	    --exclude '.DS_Store' \
	    --exclude '.git' \
	    --exclude '/cache/' \
	    --exclude '/public/projects/' \
	    lib public vendor conf depagecms@aaf.servers.depage.net:/home/depagecms/www/net.depage.edit/

pushdev: all
	rsync \
	    -k -r -v -c \
		-e "ssh -p 22" \
	    --delete \
	    --exclude '.DS_Store' \
	    --exclude '.git' \
	    --exclude '/cache/' \
	    --exclude '/public/projects/' \
	    lib public vendor conf bin depagecms@aag.servers.depage.net:/home/depagecms/www/net.depage.editbeta/

pushminime: all
	rsync \
	    -k -r -v -c \
	    --delete \
	    --exclude '.DS_Store' \
	    --exclude '.git' \
	    --exclude '/cache/' \
	    --exclude '/public/projects/' \
	    lib public vendor conf jonas@minime:/Tank/Test/www-depage/www/depagecms/net.depage.edit/
