depage-cms
==========

depage-cms a user friendly content management system (cms)
for small and medium sized websites.
At the same time it is an easily extensible php-framework to generate
dynamic web-pages and web-applications.

Features
--------

- two templating systems
    - easy php-based templating system for dynamically generated pages
    - xslt-based templating system for user editable pages
- mysql-based xml-database (depage/xmldb on top of depage/db)
- comfortable html5-form-generation with validation (depage/htmlform)
- caching class which can use different backends (depage/cache)
    - file
    - redis
- composer-based dependency management: the internal libraries
  (auth, session, router, xmldb, graphics, ...) are standalone packages
- command line interface for maintenance tasks (`bin/depage`)
- javascript and css compiled from `src/` with bun/vite (`make assets`)

Prerequisites
-------------

- PHP >= 8.3 with the following modules
    - dom- and xslt-support (for the transform pipeline)
    - pdo with the mysql driver
    - intl, mbstring, curl
    - gd and imagick (for depage/graphics)
    - redis (required by depage/cache)
    - exif and ffprobe (optional, for depage/mediainfo)
- MySQL or MariaDB
    - InnoDB support (for xmldb)
- composer 2
- bun (only for building the frontend assets, prebuilt assets are shipped)

Installation
------------

    composer install

then follow the quick start in the documentation:
https://docs.depage.net/depage-cms-manual/en/

For more information
--------------------

You can fork us at:
https://github.com/depage/depage-cms/

You find the documentation at:
https://docs.depage.net/depage-cms-manual/en/

Developer documentation is included in `Docs/Developer/`.

For more information about depage-cms go to:
https://www.depagecms.net/

License (dual)
--------------

- GPL2: http://www.gnu.org/licenses/gpl-2.0.html
- MIT: http://www.opensource.org/licenses/mit-license.php