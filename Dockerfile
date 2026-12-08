FROM php:8.3-apache

COPY docker/uploads.conf /etc/apache2/conf-available/uploads.conf

RUN docker-php-ext-install mysqli \
    && a2enconf uploads \
    && printf 'upload_max_filesize=5M\npost_max_size=8M\n' > /usr/local/etc/php/conf.d/uploads.ini

RUN set -eu; \
    for module in mpm_event mpm_worker; do \
        if [ -e "/etc/apache2/mods-enabled/${module}.load" ]; then \
            a2dismod "$module"; \
        fi; \
    done; \
    a2enmod mpm_prefork; \
    mpm_count="$(find /etc/apache2/mods-enabled -maxdepth 1 -name 'mpm_*.load' | wc -l)"; \
    [ "$mpm_count" -eq 1 ]; \
    [ -e /etc/apache2/mods-enabled/mpm_prefork.load ]; \
    apache_modules="$(apache2ctl -M 2>&1)" || { printf '%s\n' "$apache_modules"; exit 1; }; \
    printf '%s\n' "$apache_modules" | grep -Eq '^[[:space:]]+mpm_prefork_module[[:space:]]+\(shared\)$'

WORKDIR /var/www/html
COPY . /var/www/html/

RUN mkdir -p uploads/barang uploads/profil \
    && chown -R www-data:www-data uploads \
    && find uploads -type d -exec chmod 775 {} \; \
    && find uploads -type f -exec chmod 644 {} \;

ENV PORT=8080
EXPOSE 8080

CMD ["sh", "-c", "php /var/www/html/docker/import_db.php; port=${PORT:-8080}; mkdir -p uploads/barang uploads/profil; chown www-data:www-data uploads uploads/barang uploads/profil; sed -ri \"s/Listen 80/Listen ${port}/\" /etc/apache2/ports.conf; sed -ri \"s/:80>/:${port}>/\" /etc/apache2/sites-available/000-default.conf; if [ -e /etc/apache2/mods-enabled/mpm_event.load ]; then a2dismod mpm_event; fi; if [ -e /etc/apache2/mods-enabled/mpm_worker.load ]; then a2dismod mpm_worker; fi; a2enmod mpm_prefork; printf '\\n[apache diag] MPM files and symlinks:\\n'; ls -ld /etc/apache2/mods-enabled/mpm_* 2>&1 || true; printf '\\n[apache diag] LoadModule mpm_ lines:\\n'; grep -RniE '^[[:space:]]*LoadModule[[:space:]]+mpm_' /etc/apache2/ 2>&1 || true; printf '\\n[apache diag] apache2ctl -M:\\n'; apache2ctl -M 2>&1 || true; mpm_count=\"$(find /etc/apache2/mods-enabled -maxdepth 1 -name 'mpm_*.load' | wc -l)\"; if [ \"$mpm_count\" -ne 1 ] || [ ! -e /etc/apache2/mods-enabled/mpm_prefork.load ]; then echo \"[apache diag] ERROR: expected only mpm_prefork.load; found $mpm_count MPM load files\" >&2; exit 1; fi; exec apache2-foreground"]
