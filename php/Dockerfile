FROM php:8.3-fpm-alpine
RUN apk add --no-cache iputils tzdata \
 && docker-php-ext-install pdo_mysql \
 && cp /usr/share/zoneinfo/Asia/Jakarta /etc/localtime && echo "Asia/Jakarta" > /etc/timezone
RUN { echo '[www]'; echo 'clear_env = no'; echo 'catch_workers_output = yes'; } > /usr/local/etc/php-fpm.d/zz-app.conf \
 && { echo 'log_errors=On'; echo 'error_log=/var/log/php/php_error.log'; echo 'date.timezone=Asia/Jakarta'; echo 'max_execution_time=120'; echo 'post_max_size=16M'; } > /usr/local/etc/php/conf.d/zz-app.ini
