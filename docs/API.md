# Advanced PDF — API REST

Base : `/api`. Réponses en JSON. Langue des messages : en-tête `X-Locale: fr|en` (sinon la langue de l'utilisateur,
puis `Accept-Language`).

## Authentification

SPA de première partie : **cookie de session Sanctum + jeton CSRF**.

1. `GET /sanctum/csrf-cookie` dépose le cookie `XSRF-TOKEN`.
2. Chaque requête qui modifie des données renvoie ce jeton dans l'en-tête `X-XSRF-TOKEN` (axios le fait automatiquement).
3. Les requêtes doivent provenir d'une origine listée dans `SANCTUM_STATEFUL_DOMAINS`.

| Méthode | Chemin | Corps | Réponse |
|---|---|---|---|
| POST | `/auth/register` | `name, email, password, password_confirmation, locale?` | `201 {data: User}`, session ouverte |
| POST | `/auth/login` | `email, password, remember?` | `{data: User}`. 5 essais par minute (email + IP), puis `429` |
| POST | `/auth/logout` | — | `204` |
| GET | `/auth/user` | — | `{data: User}` ou `401` |
| POST | `/auth/forgot-password` | `email` | `200` avec un message identique que le compte existe ou non |
| POST | `/auth/reset-password` | `token, email, password, password_confirmation` | `200` ou `422` |
| PATCH | `/profile` | `name?, email?, locale?, company?, job_title?, phone?, timezone?` | `{data: User}` |
| PUT | `/profile/password` | `current_password, password, password_confirmation` | `200` ; les autres sessions sont déconnectées |

## Documents

Un document est toujours limité à son propriétaire : la ressource d'un autre utilisateur renvoie **404**.

| Méthode | Chemin | Notes |
|---|---|---|
| GET | `/documents` | Filtres : `q, kind, folder (ULID ou root), tag, favorites, trashed, recent, from, to, sort (name, size_bytes, created_at, updated_at, last_opened_at), direction, per_page (≤ 100), page` |
| POST | `/documents/upload` | `multipart/form-data` : `file`, `folder_id?`. Extension **et** contenu réel vérifiés ; taille max. du plan ; quota |
| GET | `/documents/{id}` | Inclut les documents dans la corbeille |
| PATCH | `/documents/{id}` | `name?` (sans `/`, `\` ni caractères de contrôle), `folder_id?` (déplacement) |
| DELETE | `/documents/{id}` | Mise à la corbeille (suppression douce) |
| POST | `/documents/{id}/restore` | Restaure depuis la corbeille |
| DELETE | `/documents/{id}/force` | Suppression définitive : ligne, fichier, vignette, versions. `409` si le document n'est pas dans la corbeille |
| DELETE | `/documents/trash` | Vide la corbeille → `{deleted: n}` |
| GET | `/documents/{id}/file` | Flux en ligne (requêtes de plage HTTP prises en charge), pour PDF.js |
| GET | `/documents/{id}/download` | Téléchargement en pièce jointe |
| GET | `/documents/{id}/thumbnail` | PNG de la première page |
| POST | `/documents/{id}/link` | `{url, expires_at}` : lien signé, valable 15 minutes, utilisable sans session |
| GET | `/documents/{id}/signed-download` | Cible du lien signé (`403` s'il a expiré ou a été modifié) |
| POST | `/documents/{id}/opened` | Met à jour `last_opened_at` (liste « Récents ») |
| POST | `/documents/{id}/favorite` | Bascule → `{is_favorite}` |
| PUT | `/documents/{id}/tags` | `{tags: string[]}` (≤ 20) ; les étiquettes existantes sont réutilisées sans tenir compte de la casse |

### Objet `Document`

```json
{
  "id": "01JD…", "name": "Contrat.pdf", "original_filename": "Contrat.pdf",
  "extension": "pdf", "kind": "pdf", "mime_type": "application/pdf",
  "size_bytes": 182044, "page_count": 6, "status": "uploaded",
  "folder_id": null, "is_favorite": true,
  "tags": [{ "id": 3, "name": "Client", "color": "blue" }],
  "pdf": { "encrypted": false, "version": "1.7", "page_size": "595 x 842 pts (A4)", "title": null, "author": null },
  "thumbnail_url": "/api/documents/01JD…/thumbnail?v=…",
  "file_url": "/api/documents/01JD…/file", "download_url": "/api/documents/01JD…/download",
  "created_at": "…", "updated_at": "…", "last_opened_at": null, "deleted_at": null
}
```

`status` : `processing` (analyse en cours), `uploaded` (prêt), `failed` (fichier illisible ; il reste téléchargeable).

## Dossiers et étiquettes

| Méthode | Chemin | Notes |
|---|---|---|
| GET | `/folders` | Liste à plat (`parent_id`) avec `documents_count` |
| POST | `/folders` | `name, parent_id?`. Nom unique par dossier parent, sans tenir compte de la casse |
| PATCH | `/folders/{id}` | `name?, parent_id?`. Un dossier ne peut pas être déplacé dans lui-même ni dans un de ses descendants |
| DELETE | `/folders/{id}` | Supprime aussi les sous-dossiers ; les documents reviennent à la racine |
| GET | `/tags` | Avec `documents_count` |
| DELETE | `/tags/{id}` | |

## Tableau de bord et outils

| Méthode | Chemin | Notes |
|---|---|---|
| GET | `/dashboard` | `stats` (documents, pages, traitements, stockage, répartition par type), `recent_documents`, `recent_activity` |
| GET | `/tools` | `{categories, tools: [{slug, category, phase, engines, status}], favorites}` |
| POST | `/tools/{slug}/favorite` | Bascule un outil favori |

`status` d'un outil : `available` · `coming_soon` (pas encore implémenté) · `unavailable` (moteur absent du
serveur) · `disabled` (désactivé par `PDF_DISABLED_TOOLS`).

## Erreurs

| Code | Signification |
|---|---|
| 401 | Non authentifié |
| 404 | Ressource inexistante **ou** appartenant à un autre utilisateur |
| 409 | Action incompatible avec l'état (ex. suppression définitive hors corbeille) |
| 413 | Requête plus grande que `post_max_size` |
| 422 | Validation : `{message, errors: {champ: [messages]}}` |
| 429 | Trop de requêtes |
| 5xx | Message générique (`APP_DEBUG=false`) ; les détails restent dans les journaux |

## À venir (Phase 2+)

`POST /api/pdf/{merge|split|organize|rotate|extract-pages|delete-pages|compress|protect}` créera une
`pdf_processing_task`, suivie par `GET /api/processing/{id}` et récupérée par `GET /api/processing/{id}/download`
(voir [ARCHITECTURE.md](ARCHITECTURE.md#4-structure-backend-laravel)).
