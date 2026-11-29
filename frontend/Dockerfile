# FuatAmca management panel. The output consists of static files served by nginx on port 80.
FROM node:22-alpine AS nodebuild
# The API address is embedded at build time; it must match the API port published in compose.
ARG VITE_API_BASE_URL
ENV VITE_API_BASE_URL=$VITE_API_BASE_URL
WORKDIR /app

# Dependencies are copied first so the npm ci layer is cached when source files change.
COPY package.json package-lock.json ./
RUN npm ci --no-fund --no-audit

COPY . .

RUN npm run build

FROM nginx:1.27-alpine AS server

COPY nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=nodebuild /app/dist /usr/share/nginx/html

EXPOSE 80

#HEALTHCHECK --interval=30s --timeout=3s --start-period=5s \
#  CMD wget -q --spider http://localhost/ || exit 1

CMD ["nginx", "-g", "daemon off;"]
