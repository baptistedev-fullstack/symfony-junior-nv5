# ATTENTION : image de développement, à ne jamais mettre en ligne.
# Elle contient les dépendances de développement et les valeurs de .env et de .env.dev, et elle tourne en root ;
# le mot de passe de la base est public. compose.yaml la lance en dev. tests/verifier-api.sh lance la même image
# en prod (APP_ENV=prod, APP_DEBUG=0, mode worker de FrankenPHP), seulement pour vérifier les erreurs de l'API.
# L'image de production vient à un niveau suivant.
FROM dunglas/frankenphp:1.14.3-php8.5.14-trixie

# intl : messages de validation traduits. pdo_pgsql : pilote PostgreSQL. pcov : mesure de la couverture des tests.
RUN install-php-extensions @composer intl zip pdo_pgsql pcov

# En-têtes du noyau, venus de l'image de base : Debian en a corrigé les failles après sa construction. À retirer quand une
# base plus récente les contient.
RUN apt-get update \
    && apt-get install --yes --no-install-recommends --only-upgrade linux-libc-dev \
    && rm -rf /var/lib/apt/lists/*

# HTTP simple sur le port 80, pour n'importe quel nom de domaine : l'image est jointe directement, sans proxy.
ENV SERVER_NAME=:80

WORKDIR /app

COPY . /app

RUN composer install --no-interaction --prefer-dist
