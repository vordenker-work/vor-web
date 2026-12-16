FROM nginx:alpine

ENV BACKEND_UPSTREAM=http://backend:8000

COPY docker/nginx/nginx.conf.template /etc/nginx/templates/default.conf.template
COPY public/ /var/www/html/public/

EXPOSE 80
