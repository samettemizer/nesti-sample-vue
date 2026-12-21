# aptman

Apartment management panel: a Laravel API (`backend/`) and a Vue 3 + PrimeVue single-page application (`frontend/`).

> **Note:** this project is a live sample by nesti-orchestrator.
>
> - [Nesti](https://github.com/samettemizer/nesti)
> - [NestiPlugins](https://github.com/NestiPlugins)

## Structure

- `backend/` – Laravel API, organised into domains under `app/Domains/`.
- `frontend/` – Vue 3 SPA that talks to the API over HTTP only.

## Development

- Backend: run the Laravel application from `backend/` (the API is served at `http://localhost:8000` by default).
- Frontend: run `npm run dev` from `frontend/` (dev server on port 5174). Set `VITE_API_BASE_URL` to point it at a different API address.
