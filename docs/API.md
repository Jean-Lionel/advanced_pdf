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
| POST | `/auth/guest` | — | `{data: User}` avec `is_guest: true` : session temporaire sans compte (limitée par adresse IP). Renvoie l'utilisateur courant s'il existe |
| GET | `/auth/providers` | — | `{data: ["google", "github"]}` : fournisseurs configurés |
| GET | `/auth/{google\|github}/redirect` | `redirect?, locale?` | Navigation pleine page vers le fournisseur |
| GET | `/auth/{google\|github}/callback` | — | Ouvre la session, puis redirige vers l'interface (`/login?error=…` en cas d'échec) |
| POST | `/auth/logout` | — | `204`. Pour un visiteur, supprime aussi ses fichiers |
| GET | `/auth/user` | — | `{data: User}` ou `401` |
| POST | `/auth/forgot-password` | `email` | `200` avec un message identique que le compte existe ou non |
| POST | `/auth/reset-password` | `token, email, password, password_confirmation` | `200` ou `422` |
| PATCH | `/profile` | `name?, email?, locale?, company?, job_title?, phone?, timezone?` | `{data: User}` |
| PUT | `/profile/password` | `current_password, password, password_confirmation` | `200` ; les autres sessions sont déconnectées |

`/auth/register`, `/auth/login` et la connexion sociale rattachent au compte les fichiers de la session invité en cours.
Un visiteur reçoit `403` sur les routes réservées aux comptes (profil, tableau de bord, dossiers, étiquettes, workflows, lots, administration).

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

## Signatures visuelles

| Méthode | Chemin | Notes |
|---|---|---|
| GET | `/signatures` | Signatures du compte, signature par défaut en premier |
| POST | `/signatures` | `multipart/form-data` : `name`, `type: typed\|drawn\|uploaded`, `image` (PNG/JPG/WEBP, ≤ 2 Mo, ≤ 2400 × 1200 px), `font?`, `is_default?`. 20 signatures max ; la première devient la signature par défaut |
| PATCH | `/signatures/{id}` | `name?`, `is_default?` |
| GET | `/signatures/{id}/image` | Image privée, réservée au propriétaire |
| PUT | `/signatures/{id}/default` | Définit la signature par défaut |
| DELETE | `/signatures/{id}` | Supprime la signature et son image privée ; la plus ancienne restante devient la signature par défaut |

Ces signatures sont des images insérées visuellement dans l'éditeur ; elles ne constituent pas une signature numérique certifiée.
Le remplissage, la création et l'aplatissement des champs AcroForm s'effectuent côté navigateur avec pdf-lib, puis le PDF
est envoyé à `POST /pdf/forms` (voir « Formulaires » ci-dessous).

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

## Outils PDF (Phases 2, 5, 6 et 7)

Chaque appel valide les options, crée une tâche et répond **202** avec l'objet `ProcessingTask` (statut `pending`).
Le client suit ensuite la tâche via `GET /api/processing/{id}`. Les documents d'entrée doivent appartenir à
l'utilisateur, ne pas être dans la corbeille et ne pas être protégés par un mot de passe. Les pages se décrivent
par des plages : `"1-3, 5, 8-end"` (`end`, `fin`, `last` ou `z` désignent la dernière page).

| Méthode | Chemin | Corps |
|---|---|---|
| POST | `/pdf/merge` | `files: [{document_id, pages?, rotate?: 0/90/180/270}]` (2 à 50 fichiers, PDF ou images), `cover_title?`, `output_name?` |
| POST | `/pdf/split` | `document_id`, `mode: every_page, every_n, ranges, after ou size`, puis `n`, `ranges[]`, `after` ou `max_size_mb` |
| POST | `/pdf/organize` | `document_id`, `pages: [{document_id?, page?, blank?, rotate?}]` (ordre du résultat), `output_name?` |
| POST | `/pdf/rotate-pages` | `document_id`, `angle: 90/180/270`, `pages?` (toutes par défaut) |
| POST | `/pdf/delete-pages` | `document_id`, `pages` (au moins une page doit rester) |
| POST | `/pdf/extract-pages` | `document_id`, `pages` (dans l'ordre voulu), `output_name?` |
| POST | `/pdf/compress` | `document_id`, `level: low, recommended, strong ou custom`, `dpi?`, `quality?` (10-95), `grayscale?`, `strip_metadata?` |
| POST | `/pdf/optimize` | `document_id` ; qpdf réécrit les flux et linéarise une copie pour l'affichage en ligne |
| POST | `/pdf/repair` | `document_id` ; qpdf tente de reconstruire les références d'un PDF illisible (un fichier chiffré doit d'abord être déverrouillé) |
| POST | `/pdf/grayscale-pdf` | `document_id` ; conversion en niveaux de gris via Ghostscript |
| POST | `/pdf/extract-images` | `document_id` ; images intégrées exportées en PNG par Poppler (limite 300 images / 500 Mo) |
| POST | `/pdf/protect-pdf` | `document_id`, `password` (8 caractères minimum), `password_confirmation` ; chiffre en AES-256 |
| POST | `/pdf/unlock-pdf` | `document_id`, `password` ; retire le chiffrement avec le mot de passe fourni |
| POST | `/pdf/add-watermark` | `multipart/form-data` : `document_id`, `overlay` (PDF d’une page par page source, ≤ 50 Mo) |

Les conversions de la phase 5 prennent `document_ids: [id]`. Les outils image vers PDF acceptent de 1 à 30 images ;
les autres conversions acceptent un document. Les entrées doivent correspondre au type attendu et appartenir à
l’utilisateur. La résolution des exports image est réglable avec `dpi` (72–300) ; l’OCR accepte `languages` parmi
`eng`, `fra`, `swa` et leurs combinaisons.

| Méthode | Chemin | Entrée → résultat |
|---|---|---|
| POST | `/pdf/pdf-to-word` | PDF → DOCX éditable (LibreOffice) |
| POST | `/pdf/pdf-to-excel` | PDF → XLSX, texte extrait en lignes et colonnes approximatives |
| POST | `/pdf/pdf-to-powerpoint` | PDF → PPTX, une diapositive image par page |
| POST | `/pdf/pdf-to-jpg`, `/pdf/pdf-to-png` | PDF → un document image par page (`dpi?`) |
| POST | `/pdf/pdf-to-text`, `/pdf/extract-text` | PDF → TXT UTF-8 (Poppler) |
| POST | `/pdf/word-to-pdf`, `/pdf/excel-to-pdf`, `/pdf/powerpoint-to-pdf` | Document bureautique → PDF (LibreOffice) |
| POST | `/pdf/html-to-pdf` | HTML → PDF (LibreOffice) |
| POST | `/pdf/image-to-pdf` | Images → PDF multipage (ordre de `document_ids`) |
| POST | `/pdf/ocr-pdf` | PDF → PDF consultable (`languages?`, OCRmyPDF + Tesseract) |

Limites : 30 lancements par minute, et la limite quotidienne du plan (50 par jour pour le plan gratuit, réponse `429`).

## Éditeur (Phase 3)

| Méthode | Chemin | Notes |
|---|---|---|
| POST | `/pdf/edit` | `multipart/form-data` : `document_id`, `overlay` (PDF exporté par le navigateur, même nombre de pages que le document), `mode: replace ou copy`, `objects?`, `output_name?`. File d'attente comme les autres outils ; l'overlay est supprimé après usage (pas de relance possible) |
| GET / PUT / DELETE | `/documents/{id}/draft` | Brouillon de l'éditeur : `{state}` (JSON, 12 Mo max). Un brouillon par utilisateur et par document |
| GET | `/documents/{id}/versions` | Versions précédentes (créées par `mode=replace`), avec `download_url` |
| GET | `/documents/{id}/versions/{v}/download` | Télécharge une version |
| POST | `/documents/{id}/versions/{v}/restore` | Rend une version courante ; le contenu actuel devient une nouvelle version |

Les versions comptent dans le quota de stockage. `file_url` d'un document inclut `?v=` (empreinte du contenu) pour
que les visionneuses rechargent le fichier après une modification.

Les mots de passe de protection/déverrouillage sont chiffrés dans les options de tâche, masqués des réponses API,
puis effacés à la fin ou à l'annulation du traitement. Ces tâches ne peuvent pas être relancées : saisissez de nouveau
le mot de passe pour réessayer.
Le filigrane texte est exporté par le navigateur en PDF vectoriel puis superposé par qpdf ; le document source n'est pas modifié.
La rédaction et l'aplatissement s'effectuent entièrement dans le navigateur, puis le résultat est importé comme nouveau document.
Ils rasterisent toutes les pages à 216 dpi ; la rédaction brûle les zones noires dans l'image, supprimant le texte sous-jacent.
Le retrait d'annotations, la modification des métadonnées, la création de signets, la numérotation et les en-têtes/pieds
de page s'effectuent également dans le navigateur avec pdf-lib ; ils créent une copie et ne nécessitent pas de point d'accès supplémentaire.
Le retrait des annotations peut cibler les commentaires, les marques de texte, les dessins, les liens ou les champs AcroForm.
Le rognage (CropBox), le redimensionnement, le N-up A4 paysage et la numérotation Bates sont également traités localement
avec pdf-lib ; ils enregistrent une nouvelle copie. Le rognage ne supprime pas confidentiellement le contenu hors cadre.
La comparaison rend les pages de même numéro côté navigateur à environ 80 dpi, ignore un faible bruit de rendu et mesure
la proportion de pixels différents. Elle est limitée à 100 pages et ne constitue pas un diff sémantique ou une preuve juridique.

## Formulaires (Phase 4)

| Méthode | Chemin | Notes |
|---|---|---|
| POST | `/pdf/forms` | `multipart/form-data` : `document_id`, `file` (PDF complet reconstruit par le navigateur, même nombre de pages), `mode: replace ou copy`, `fields?`, `links?`, `flattened?`. Le serveur réécrit le fichier avec qpdf (validation, normalisation) ; le fichier envoyé est supprimé après usage |

Signer un document utilise l'éditeur : la signature est une image placée sur la page et enregistrée via `/pdf/edit`.
Ce sont des **signatures visuelles**, pas des signatures numériques certifiées.

## Traitements

| Méthode | Chemin | Notes |
|---|---|---|
| GET | `/processing` | Historique paginé (`status?`, `tool?`, `per_page?`) |
| GET | `/processing/{id}` | `status` (`pending`, `processing`, `completed`, `failed`, `cancelled`), `progress`, `inputs`, `outputs` (documents créés), `result` (ex. `original_bytes`, `output_bytes`, `reduction_percent`, `already_optimized`), `error_code`, `error_message` |
| POST | `/processing/{id}/cancel` | Annule une tâche en attente ou en cours (`409` si elle est terminée) |
| POST | `/processing/{id}/retry` | Relance avec les mêmes options (`202`) |
| GET | `/processing/{id}/download` | Un résultat : le fichier. Plusieurs : une archive ZIP |
| POST | `/processing/batch` | `{tool, document_ids}` : applique l’optimisation, la réparation, les niveaux de gris ou l’extraction d’images à 1–20 PDF |

## Workflows et administration

| Méthode | Chemin | Notes |
|---|---|---|
| GET / POST | `/workflows` | Liste ou crée un workflow (1–10 étapes parmi optimiser, réparer, niveaux de gris) |
| PUT / DELETE | `/workflows/{id}` | Met à jour ou supprime un workflow appartenant à l’utilisateur |
| POST | `/workflows/{id}/steps/{position}/run` | Lance une étape sur `{document_id}` et lie la tâche au workflow |
| GET | `/admin` | Statistiques générales et utilisateurs paginés (administrateurs seulement) |
| PATCH | `/admin/users/{id}` | Modifie `role` (`user`/`admin`) et/ou `plan` (`free`/`premium`/`enterprise`); le dernier administrateur ne peut pas être rétrogradé |

L’interface exécute les étapes d’un workflow dans l’ordre et transmet chaque document résultat à l’étape suivante.
Les traitements par lots acceptent jusqu’à 20 PDF par requête; chaque fichier reste une tâche indépendante et consultable dans l’historique.
L’extraction d’images exporte des PNG et refuse un résultat dépassant 300 images ou 500 Mo.

Codes d'erreur (`error_code`) : `encrypted`, `unlock_failed`, `invalid_pages`, `cannot_delete_all`, `document_missing`, `output_limit`,
`quota_exceeded`, `tool_unavailable`, `cancelled`, `timeout`, `processing_failed`. Les détails techniques restent dans `processing_logs`.
