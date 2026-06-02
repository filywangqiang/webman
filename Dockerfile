FROM php:8.3.22-cli-alpine

RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

RUN sed -i 's/dl-cdn.alpinelinux.org/mirrors.aliyun.com/g' /etc/apk/repositories \
  && apk update --no-cache \
  && docker-php-source extract

# install extensions
RUN docker-php-ext-install pdo pdo_mysql -j$(nproc) pcntl

# enable opcache and pcntl
RUN docker-php-ext-enable opcache pcntl
RUN docker-php-source delete \
    rm -rf /var/cache/apk/*

# ============================================
# 1️⃣ 安装系统依赖（编译 + 运行时）
# ============================================
RUN apk add --no-cache --virtual .build-deps \
    git \
    unzip \
    curl \
    gcc \
    g++ \
    make \
    autoconf \
    pkgconf \
    openssl-dev \
    cyrus-sasl-dev \
    nghttp2-dev \
    liburing-dev \
    php83-dev

# ============================================
# 2️⃣ 安装 Composer（官方方式）
# ============================================
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer
# 或者不用多阶段构建（二选一）：
# RUN curl -sS https://getcomposer.org/installer | php \
#     && mv composer.phar /usr/bin/composer

# ============================================
# 3️⃣ 安装 PIE（PHP 官方扩展安装器）
# ============================================
RUN curl -L --output /usr/local/bin/pie \
    https://github.com/php/pie/releases/latest/download/pie.phar \
    && chmod +x /usr/local/bin/pie

# ============================================
# 4️⃣ 安装 MongoDB 扩展
# ============================================
RUN pie install mongodb/mongodb-extension

# ============================================
# 5️⃣ 安装 Swoole 扩展
# ============================================
RUN pie install swoole/swoole

# ============================================
# 5️⃣ 安装 redis 扩展
# ============================================
RUN pie install phpredis/phpredis

# ============================================
# 6️⃣ 清理编译依赖（大幅瘦身）
# ============================================
RUN apk del .build-deps

RUN mkdir -p /app
WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install --no-interaction --optimize-autoloader --ignore-platform-reqs

COPY . .
RUN composer dump-autoload --optimize