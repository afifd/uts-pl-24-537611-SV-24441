# Stage 1: Build Vue SPA
FROM docker.io/library/node:24-alpine AS builder

WORKDIR /app

# Copy package definitions first for layer caching
COPY package.json package-lock.json ./

# Install exact dependencies
RUN npm ci

# Copy application source code
COPY . .

# Build production bundle
RUN npm run build

# Stage 2: Serve with non-root Nginx
FROM docker.io/library/nginx:1.31.7-alpine

# Upgrade Alpine OS packages and configure Nginx for unprivileged non-root execution
RUN apk upgrade --no-cache \
    && sed -i 's/^user  nginx;/# user nginx (running directly as USER nginx);/' /etc/nginx/nginx.conf \
    && sed -i 's|pid        /run/nginx.pid;|pid        /tmp/nginx.pid;|' /etc/nginx/nginx.conf \
    && chown -R nginx:nginx /var/cache/nginx /var/log/nginx /etc/nginx/conf.d \
    && chmod -R 750 /var/cache/nginx /var/log/nginx

# Copy custom Nginx configuration (unprivileged port 8080) for Vue SPA routing
COPY --chown=nginx:nginx nginx.conf /etc/nginx/conf.d/default.conf

# Copy compiled assets from builder stage with nginx ownership
COPY --from=builder --chown=nginx:nginx /app/dist /usr/share/nginx/html

EXPOSE 8080

USER nginx

CMD ["nginx", "-g", "daemon off;"]
