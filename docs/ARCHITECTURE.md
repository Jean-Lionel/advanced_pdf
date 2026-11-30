# Advanced PDF — Architecture & feuille de route

> *Everything you need to work with PDFs.*

Ce document couvre la « première tâche » du cahier des charges : analyse des besoins, architecture,
structure des dossiers, schéma de données, moteurs de traitement, limites techniques, feuille de route et MVP.
Le design system est décrit dans [DESIGN_SYSTEM.md](DESIGN_SYSTEM.md), l'API dans [API.md](API.md).

---

## 1. Analyse des besoins

Advanced PDF est un **espace de travail PDF** (pas une collection de pages d'outils) :

| Axe | Ce que ça implique techniquement |
|---|---|
| Plus de 40 outils dans 6 catégories | Un **registre d'outils** unique (backend) décrivant chaque outil, son statut (`available` / `coming_soon` / `disabled`) et les moteurs dont il dépend. L'UI affiche le catalogue à partir de ce registre : aucun bouton factice. |
| Traitements lourds (OCR, conversion, compression) | **Asynchrones** via Laravel Queue ; chaque opération est une `pdf_processing_task` avec statut, progression, journal et résultat. |
| Documents confidentiels | Stockage **privé** (jamais d'URL publique), politiques d'accès par propriétaire, liens de téléchargement temporaires signés, nettoyage automatique, journal d'audit. |
| Plusieurs moteurs (qpdf, Ghostscript, Poppler, LibreOffice, OCRmyPDF…) | **Architecture d'adaptateurs** : chaque moteur est une classe qui encapsule un binaire et déclare ses capacités ; un service par opération choisit le moteur. |
| SaaS évolutif (Free / Premium / Enterprise) | Table `subscriptions` + limites par plan (quota de stockage, taille de fichier, opérations par jour), sans paiement dans le MVP. |
| FR / EN, responsive | vue-i18n côté front, colonne `locale` côté utilisateur ; layout avec sidebar qui devient un tiroir sur mobile. |

---

## 2. Architecture système

```
┌───────────────────────────── Navigateur ─────────────────────────────┐
│  Vue 3 + TS SPA  (Pinia, Vue Router, vue-i18n, Tailwind, PDF.js)     │
│  — rendu PDF côté client (PDF.js) ; overlays d'édition (Phase 3)      │
└───────────────┬──────────────────────────────────────────────────────┘
                │  HTTPS, cookie de session Sanctum (SPA) + CSRF
┌───────────────▼──────────────────────────────────────────────────────┐
│  Laravel 12 API  (/api/*)                                             │
│  Controllers → FormRequests → Actions/Services → Models (Policies)    │
│        │                                   │                          │
│        │ dispatch                          │ Storage (disque privé)   │
│  ┌─────▼──────────┐                 ┌──────▼─────────┐                │
│  │ Queue (database│  → Workers →    │ storage/app/   │                │
│  │  puis Redis)   │                 │ private/...    │                │
│  └─────┬──────────┘                 └────────────────┘                │
│        │                                                              │
│  ┌─────▼────────────── Pdf\Engines (adaptateurs) ─────────────────┐   │
│  │ Poppler │ qpdf │ Ghostscript │ LibreOffice │ OCRmyPDF │ ImageMagick│
│  └────────────────────────────────────────────────────────────────┘   │
└───────────────┬──────────────────────────────────────────────────────┘
                │
          MySQL 8 (données) · Redis (cache/queue, optionnel)
```

**Choix clés**

- **Auth SPA Sanctum par cookie** (pas de jeton en `localStorage`, donc pas exposé au XSS). En dev, Vite relaie
  `/api` et `/sanctum` vers Laravel : même origine, cookies simples. En prod, front et API sur le même domaine
  (ou sous-domaines avec `SANCTUM_STATEFUL_DOMAINS`). Des jetons d'accès personnels restent possibles pour une future API publique.
- **Identifiants ULID** pour les ressources exposées (documents, dossiers, tâches, signatures, workflows) : non
  énumérables, triables par date.
- **File d'attente `database`** pour le MVP (Redis n'est pas requis) ; passage à Redis par simple variable d'env.
- **Python uniquement si nécessaire** (ex. comparaison visuelle avancée, PDF→DOCX haute fidélité via `pdf2docx`).

---

## 3. Structure frontend

```
frontend/src/
├── main.ts                 # bootstrap (pinia, router, i18n)
├── App.vue
├── assets/main.css         # Tailwind + tokens du design system (@theme)
├── api/                    # client axios + modules par ressource
│   ├── http.ts
│   ├── auth.ts  documents.ts  folders.ts  tools.ts  dashboard.ts
├── stores/                 # Pinia : auth, documents, tools, ui (toasts, drawer)
├── router/index.ts         # routes + gardes d'authentification
├── i18n/                   # fr.ts, en.ts
├── layouts/                # AppLayout (sidebar + topbar), AuthLayout
├── components/
│   ├── ui/                 # Button, Input, Modal, Dropdown, Badge, Spinner, EmptyState…
│   ├── layout/             # Sidebar, Topbar, MobileDrawer, Logo
│   ├── documents/          # DocumentGrid, DocumentRow, DocumentActions, UploadDropzone…
│   ├── tools/              # ToolCard, ToolGrid
│   └── viewer/             # PdfViewer (PDF.js), PageThumbnails
├── views/
│   ├── auth/               # Login, Register, ForgotPassword, ResetPassword
│   ├── DashboardView.vue  ToolsView.vue  DocumentsView.vue  DocumentViewerView.vue
│   ├── SettingsView.vue   ComingSoonView.vue
│   └── tools/              # (Phase 2+) un écran par outil, sur un gabarit commun ToolRunner
├── composables/            # useUpload, useFormat, useDebounce…
└── types/                  # types TS partagés (Document, Folder, Tool…)
```

## 4. Structure backend (Laravel)

```
backend/app/
├── Http/
│   ├── Controllers/Api/    # AuthController, DocumentController, FolderController, TagController,
│   │                       # DashboardController, ToolController, ProfileController, (Phase 2) PdfToolController…
│   ├── Requests/           # validation (UploadDocumentRequest, UpdateDocumentRequest…)
│   └── Resources/          # DocumentResource, FolderResource, UserResource…
├── Actions/Documents/      # StoreUploadedDocument, MoveDocumentToTrash, RestoreDocument, PurgeDocument
├── Enums/                  # ProcessingStatus, DocumentKind, PlanTier, ToolStatus
├── Events/ Listeners/      # DocumentUploaded → GenerateThumbnail, LogActivity
├── Jobs/                   # InspectDocument (pages + vignette), (Phase 2) RunPdfTask
├── Models/                 # User, UserProfile, Document, DocumentFolder, DocumentTag, DocumentVersion,
│                           # PdfProcessingTask, ProcessingLog, Signature, Workflow, WorkflowStep,
│                           # Favorite, Subscription, UsageStatistic, ActivityLog
├── Pdf/
│   ├── Engines/            # BinaryEngine (base), PopplerEngine, QpdfEngine, GhostscriptEngine,
│   │                       # LibreOfficeEngine, ImageMagickEngine, OcrMyPdfEngine
│   ├── Operations/         # (Phase 2+) MergeOperation, SplitOperation, CompressOperation…
│   ├── EngineRegistry.php  # détection des binaires disponibles
│   └── ToolRegistry.php    # catalogue d'outils (config/tools.php) + statut effectif
├── Policies/               # DocumentPolicy, FolderPolicy
├── Services/               # ActivityLogger, StorageQuota, DocumentSearch
└── Console/Commands/       # pdf:doctor (diagnostic moteurs), documents:purge-trash, files:cleanup-temp
```

**Pipeline d'une opération PDF (Phase 2+)**

1. `POST /api/pdf/{tool}` → FormRequest valide les options + l'accès aux documents.
2. Création d'une `PdfProcessingTask` (`pending`) → dispatch `RunPdfTask`.
3. Le job résout l'`Operation` correspondante, travaille dans un **répertoire temporaire isolé par tâche**,
   appelle le(s) moteur(s), écrit le résultat sur le disque privé, crée un `Document` (ou une `DocumentVersion`).
4. Statut → `completed` / `failed` ; les erreurs détaillées vont dans `processing_logs`, l'utilisateur voit un message générique.
5. Le front interroge `GET /api/processing/{id}` (puis WebSocket/Reverb plus tard).

---

## 5. Schéma de base de données

Toutes les tables ont `created_at` / `updated_at`. **FK** = clé étrangère avec `cascadeOnDelete` sauf mention.

| Table | Colonnes principales | Index / notes |
|---|---|---|
| `users` | id, name, email (unique), password, role (`user`/`admin`), locale, email_verified_at, remember_token | |
| `user_profiles` | id, user_id FK (unique), company, job_title, phone, avatar_path, timezone, preferences (json) | 1–1 avec users |
| `subscriptions` | id, user_id FK, plan (`free`/`premium`/`enterprise`), status, storage_quota_bytes, max_file_size_bytes, daily_task_limit, starts_at, ends_at | index (user_id, status) |
| `document_folders` | id (ulid), user_id FK, parent_id FK→self (nullOnDelete), name | unique (user_id, parent_id, name) |
| `documents` | id (ulid), user_id FK, folder_id FK (nullOnDelete), source_task_id (nullable), name, original_filename, stored_filename, storage_disk, storage_path, mime_type, extension, kind (`pdf`/`image`/`word`/`excel`/`powerpoint`/`other`), size_bytes, page_count, checksum_sha256, status, thumbnail_path, metadata (json), last_opened_at, deleted_at | index (user_id, deleted_at, updated_at), (user_id, kind), (user_id, name) |
| `document_tags` | id, user_id FK, name, color | unique (user_id, name) |
| `document_tag_relations` | document_id FK, document_tag_id FK | PK composite |
| `document_versions` | id, document_id FK, version, storage_path, size_bytes, checksum_sha256, created_by_task_id, note | unique (document_id, version) |
| `pdf_processing_tasks` | id (ulid), user_id FK, workflow_id (nullable), tool, status, progress, options (json), input_document_ids (json), output_document_ids (json), error_code, error_message (sûr pour l'utilisateur), started_at, finished_at | index (user_id, status, created_at) |
| `processing_logs` | id, task_id FK, level, message, context (json) | index task_id |
| `signatures` | id (ulid), user_id FK, name, type (`typed`/`drawn`/`uploaded`), font, storage_path, is_default | |
| `workflows` | id (ulid), user_id FK, name, description, is_active | |
| `workflow_steps` | id, workflow_id FK, position, tool, options (json) | unique (workflow_id, position) |
| `favorites` | id, user_id FK, favoritable_type (`document`/`tool`), favoritable_id (string) | unique (user_id, favoritable_type, favoritable_id) |
| `usage_statistics` | id, user_id FK (nullable), date, tool, tasks_count, input_bytes, output_bytes | unique (user_id, date, tool) |
| `activity_logs` | id, user_id FK (nullOnDelete), action, subject_type, subject_id, properties (json), ip_address, user_agent, created_at | index (user_id, created_at), (action) |

Les tables Laravel standard (`sessions`, `cache`, `jobs`, `failed_jobs`, `password_reset_tokens`,
`personal_access_tokens`) sont conservées.

---

## 6. Moteurs de traitement

| Moteur | Rôle | Statut sur la machine de dev |
|---|---|---|
| **Poppler** (`pdfinfo`, `pdftoppm`, `pdftotext`, `pdfimages`, `pdfseparate`, `pdfunite`) | Inspection, vignettes, PDF→images/texte, extraction d'images | ✅ installé |
| **qpdf** | Fusion, séparation, sélection/réordonnancement/rotation de pages, chiffrement AES-256, déchiffrement, réparation, linéarisation | ✅ installé — requis pour les phases 2 et 3 |
| **Ghostscript** | Compression (rééchantillonnage d'images), niveaux de gris, aplatissement, réparation de secours | ✅ installé |
| **LibreOffice** (headless) | Word/Excel/PowerPoint/HTML → PDF | ✅ installé |
| **OCRmyPDF + Tesseract** | OCR, PDF « cherchable », redressement (deskew) | ❌ à installer (`sudo apt install ocrmypdf tesseract-ocr-fra tesseract-ocr-swa …`) |
| **ImageMagick** | Images → PDF, TIFF | ✅ installé (v6 ; la politique de sécurité bloque parfois les PDF, on passera par `img2pdf` ou Ghostscript si besoin) |
| **pdf-lib (front)** | Application des overlays visuels d'édition/signature et remplissage/création/aplatissement AcroForm côté client (Phases 3–4) | npm |
| **Python (optionnel)** | `pdf2docx` (PDF→Word), `pikepdf` (rédaction réelle), comparaison visuelle | Phase 5+ |

`php artisan pdf:doctor` affiche quels moteurs sont détectés ; un outil dont un moteur requis manque est
automatiquement marqué indisponible dans le catalogue.

---

## 7. Limites techniques identifiées (à assumer honnêtement dans l'UI)

1. **Édition du texte existant** : un PDF n'a pas de « paragraphes », seulement des glyphes positionnés avec
   des polices souvent sous-ensemblées. Stratégie : détection (texte natif vs scanné, polices embarquées
   complètes ou non) → remplacement par *masquage + nouveau texte* avec la police la plus proche ; on l'annonce
   comme tel. Jamais de promesse d'édition « parfaite ».
2. **PDF → Word/Excel/PowerPoint** : la fidélité dépend de la structure du PDF ; tableaux et mises en page
   complexes sont approximatifs. LibreOffice importe les PDF en Draw (pas en Writer). Prévoir `pdf2docx` en microservice.
3. **Rédaction** : un rectangle noir n'est pas une rédaction. Advanced PDF rasterise chaque page et brûle les zones
   dans les pixels d'une nouvelle copie ; le texte n'est pas conservé, mais le document perd son texte sélectionnable.
4. **Signatures** : la Phase 4 livre des signatures **visuelles**. Une signature **numérique** (PAdES, certificat
   X.509, horodatage) est un module distinct et ne sera pas présentée comme juridiquement certifiée avant d'exister.
5. **Conversion PDF vers Office** : Word et les tableaux Excel sont des conversions approximatives ; PDF vers PowerPoint conserve chaque page sous forme d'image. L'interface décrit ces limites.
6. **Déverrouillage** : uniquement avec le mot de passe fourni par l'utilisateur. Aucun contournement.
7. **Compression** : Ghostscript est **avec perte** dès qu'il rééchantillonne les images ; l'UI l'indique.
   Certains PDF déjà optimisés grossissent : on renvoie alors l'original.
8. **OCR du kirundi** : Tesseract n'a pas de modèle `run` officiel. FR/EN/SW sont proposés comme alternatives
   et l'entraînement d'un modèle comme piste ultérieure.
9. **Limites PHP** : `upload_max_filesize` vaut 2 Mo par défaut ; le script de dev lance PHP avec des limites
   relevées, et la prod doit les configurer (PHP-FPM + Nginx `client_max_body_size`).
10. **Fichiers malveillants** : le traitement par binaires externes est une surface d'attaque. Exécution avec
   délais (timeouts), répertoires temporaires isolés, pas d'interpolation shell (tableaux d'arguments),
   point d'accroche pour ClamAV.

---

## 8. Feuille de route

| Phase | Contenu | Livrable « fini » |
|---|---|---|
| **1 — Fondations** ✅ livrée | Auth complète, layout, dashboard, upload, stockage privé, documents (dossiers, tags, favoris, corbeille, recherche), catalogue d'outils, visionneuse PDF.js, i18n FR/EN | Tests de fonctionnalités verts |
| **2 — Outils cœur** ✅ livrée | Fusionner, séparer, organiser, tourner, supprimer, extraire des pages, compresser + pipeline `pdf_processing_tasks`, écran générique « ToolRunner », historique des traitements | Chaque outil testé sur de vrais PDF |
| **3 — Éditeur** ✅ livrée | Overlays Fabric.js (texte, notes, images, formes, surlignage, masquage, réécriture du texte existant), annuler/rétablir, brouillon automatique ; export vectoriel pdf-lib + `qpdf --overlay` ; enregistrement en place (versions restaurables) ou en copie | Liens et rognage déplacés en phases 4 et 7 (non compatibles avec l'overlay) |
| **4 — Signature & formulaires** ✅ livrée | Bibliothèque de signatures visuelles (dessinée, saisie, importée) placées via l'éditeur ; formulaires AcroForm (remplissage, création de champs, aplatissement, export JSON) et liens, reconstruits avec pdf-lib puis normalisés par qpdf | La signature numérique certifiée (PAdES, X.509) reste un module distinct à concevoir |
| **5 — Conversion & OCR** ✅ livrée | Office↔PDF, PDF↔images, PDF→texte, OCR multilingue FR/EN/SW | conversions réelles via file de traitements |
| **6 — Sécurité** ✅ livrée | Protéger/déverrouiller (AES-256), filigrane texte, rédaction raster réelle, aplatissement raster et retrait sélectif des annotations | Les mots de passe sont chiffrés en attente puis effacés après traitement |
| **7 — Avancé** ✅ livrée | Optimisation/linéarisation, réparation qpdf, métadonnées, signets, numérotation, en-têtes/pieds de page, comparaison, extraction de texte et d'images, rognage, redimensionnement, niveaux de gris, N-up, Bates, workflows, lots et administration | Les outils de document créent une copie ; workflows et lots persistent via les tâches |

## 9. MVP

**MVP = Phases 1 + 2 + Protect PDF**, soit 8 outils réellement opérationnels : *Merge, Split, Organize,
Rotate, Delete pages, Extract pages, Compress, Protect*, sur une base de gestion documentaire complète.
Tout le reste du catalogue est visible mais marqué « Bientôt disponible » et non cliquable.
