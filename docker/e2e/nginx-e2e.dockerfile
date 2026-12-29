# Image nginx e2e autonome : public/ (assets statiques, bundles EasyAdmin déjà
# générés) est copie a la construction, jamais bind-monte depuis Windows.
# Build context attendu : la racine du depot (../.. depuis docker/e2e/).
FROM nginx:1.27-alpine@sha256:65645c7bb6a0661892a8b03b89d0743208a18dd2f3f17a54ef4b76fb8e2f2a10

LABEL maintainer="Laurent HADJADJ <laurent_h@me.com>"

COPY docker/e2e/nginx.conf /etc/nginx/conf.d/default.conf
COPY public /var/www/public
