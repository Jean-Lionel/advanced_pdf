# Advanced PDF

> *Everything you need to work with PDFs.*

Plateforme professionnelle de gestion et de traitement de documents PDF : SPA **Vue 3 + TypeScript**,
API **Laravel 12**, **MySQL 8**, moteurs de traitement spécialisés (Poppler, qpdf, Ghostscript, LibreOffice, OCRmyPDF).

| Document | Contenu |
|---|---|
| [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) | Analyse, architecture, structure des dossiers, schéma de base de données, moteurs, limites, feuille de route, MVP |
| [docs/DESIGN_SYSTEM.md](docs/DESIGN_SYSTEM.md) | Couleurs, typographie, composants, responsive |
| [docs/API.md](docs/API.md) | Points d'accès REST |

## État : Phase 1 — Fondations ✅

- Authentification complète : inscription, connexion, déconnexion, mot de passe oublié et réinitialisation, profil, changement de mot de passe.
- Tableau de bord : statistiques réelles, import par glisser-déposer, documents récents, activité.
- Espace documents : upload multiple avec progression, dossiers imbriqués, étiquettes, favoris, recherche et filtres (type, étiquette, dates), tri, grille ou liste, corbeille avec restauration et suppression définitive, liens de téléchargement temporaires signés.
- Analyse automatique en file d'attente : nombre de pages, métadonnées et vignette (Poppler).
- Visionneuse PDF.js : miniatures, zoom, page entière ou largeur, plein écran, raccourcis clavier, ouverture des PDF protégés avec leur mot de passe (côté navigateur uniquement).
- Catalogue des 46 outils, avec leur statut réel fourni par le serveur. Les outils pas encore implémentés sont affichés « Bientôt » et ne sont pas cliquables : aucun faux bouton.
- Interface en français et en anglais, responsive (tiroir de navigation sur mobile).
- Sécurité : stockage privé, contrôle du contenu réel des fichiers, quotas par plan, accès réservé au propriétaire (un document d'un autre utilisateur renvoie une 404), limitation de débit, journal d'audit.

## État : Phase 2 — Outils de base ✅

Sept outils fonctionnent de bout en bout sur de vrais fichiers, en file d'attente, avec progression, annulation et historique :

| Outil | Moteur | Ce qu'il fait |
|---|---|---|
| Fusionner | qpdf | PDF et images, ordre par glisser-déposer, sélection de pages et rotation par fichier, page de couverture |
| Séparer | qpdf | Points de coupe visuels, plages, chaque page, toutes les N pages, par taille ; résultat dans un sous-dossier + ZIP |
| Organiser les pages | qpdf | Réordonner, dupliquer, pivoter, supprimer, page blanche, import de pages d'autres PDF, annuler/rétablir |
| Pivoter / Supprimer / Extraire des pages | qpdf | Sélection visuelle ou par plage (« 1-3, 5, 8-fin ») |
| Compresser | Ghostscript + qpdf | Faible / recommandée / forte / personnalisée (dpi, qualité JPEG, niveaux de gris, métadonnées) ; garde l'original si rien n'est gagné |

Chaque résultat devient un document dans le dossier de l'original et peut être enchaîné avec un autre outil (« Continuer avec »).
La page **Historique** liste tous les traitements (téléchargement, ZIP, relance, annulation).

## État : Phase 3 — Éditeur PDF ✅

Éditeur à `/edit/{document}` (bouton **Modifier** dans la visionneuse et le menu des documents, ou les outils
*Éditer un PDF*, *Annoter*, *Ajouter du texte*, *Ajouter des images*) :

- **Ajouts** : texte (polices Helvetica, Times, Courier ; gras, italique, souligné, alignement), notes, images (PNG/JPG/WEBP),
  surlignage, soulignement, texte barré, masque blanc, rectangles, ellipses, lignes, flèches, dessin à main levée.
- **Modifier le texte existant** : le texte cliqué est masqué puis réécrit à la même place (la police peut légèrement différer).
- Déplacer, redimensionner, pivoter ; panneau de propriétés (couleur, remplissage, épaisseur, opacité, position, rotation) ;
  annuler/rétablir, copier/coller, dupliquer, premier/arrière-plan, raccourcis clavier (V, T, H, R…, Ctrl+Z/Y/C/V/D/S, flèches).
- **Brouillon enregistré automatiquement** sur le serveur, proposé à la réouverture.
- **Enregistrer** met à jour le document et conserve la version précédente (restaurable via l'API des versions) ;
  **Enregistrer une copie** crée un nouveau document.

Fonctionnement : le navigateur exporte les ajouts en PDF vectoriel (pdf-lib, texte sélectionnable), le serveur l'appose sur
l'original avec `qpdf --overlay` : texte, liens, formulaires et signets d'origine sont conservés.
Limites assumées : les ajouts sont intégrés au contenu des pages (pas d'annotations PDF éditables ailleurs), les polices
standard ne couvrent que les alphabets d'Europe occidentale, et le **masque blanc ne supprime pas** le contenu caché
(utilisez l'outil « Rédaction » pour supprimer définitivement les informations).

## État : Phase 4 — Signature & formulaires ✅

- Bibliothèque de signatures visuelles tapées, dessinées ou importées, avec choix d'une signature par défaut.
- Insertion d'une signature enregistrée dans l'éditeur ; elle reste un ajout visuel et n'est pas une signature numérique certifiée.
- Remplissage des champs AcroForm texte, cases à cocher, listes déroulantes et boutons radio.
- Création de champs texte, cases à cocher et listes déroulantes ; l'enregistrement aplatit les champs et ajoute le résultat comme nouveau document.

Le remplissage et la création de formulaires s'exécutent dans le navigateur avec pdf-lib. Ils ne modifient pas le document source.
Les PDF chiffrés ou les types de champs AcroForm non pris en charge doivent être traités avec un autre outil.

## État : Phase 4 — Signature & formulaires ✅

**Signer** (outil *Signer un PDF*, bouton *Signer* du menu, ou touche **G** dans l'éditeur) :
- Bibliothèque personnelle de signatures (20 max.) : **dessinée** (souris, doigt, stylet), **saisie** dans une police
  manuscrite (Great Vibes, Dancing Script, Satisfy, Caveat — auto-hébergées) ou **importée** (PNG/JPG, fond blanc rendu transparent).
  Signature par défaut, suppression ; images PNG privées, recadrées automatiquement.
- Placement sur la page puis déplacement, redimensionnement, rotation, opacité ; mentions **date du jour**, **nom**, **fonction**.
- Il s'agit d'une **signature visuelle** (image apposée), clairement présentée comme telle : ce n'est pas une signature
  électronique certifiée (certificat X.509, horodatage).

**Formulaires & liens** (`/forms/{document}` ; outils *Remplir un formulaire* et *Ajouter des liens*) :
- Remplissage des champs AcroForm existants (texte, zone de texte, case, boutons radio, liste déroulante, liste multiple).
- Création de champs : texte, multi-ligne, case à cocher, groupe de boutons radio, liste déroulante, date ; nom, valeur par
  défaut, options, obligatoire, taille de police. Liens vers une adresse web ou une page du document.
- Option **aplatir** (les champs deviennent du contenu fixe) ; export des données en **JSON**.
- Le PDF est reconstruit dans le navigateur (pdf-lib), puis validé et normalisé par le serveur (`qpdf`) ;
  enregistrement en place (version précédente conservée) ou en copie.

## État : Phase 5 — Conversion & OCR ✅

- PDF vers Word (DOCX), Excel (XLSX), PowerPoint (PPTX), images JPG/PNG ou texte brut.
- Word/Excel/PowerPoint et HTML vers PDF ; jusqu’à 30 images vers un PDF multipage.
- OCR PDF en français, anglais ou swahili (langues installées sur le serveur).
- Les conversions sont asynchrones et leurs résultats sont enregistrés dans la bibliothèque.

PDF vers Excel extrait le texte et répartit les lignes en cellules selon les espaces présents ; il ne reconstruit pas
parfaitement les tableaux. PDF vers PowerPoint crée une diapositive image par page. PDF vers Word reste une conversion
approximative, selon la mise en page source. Les scans nécessitent l’OCR.

## Phase 6 — Sécurité ✅

- **Protéger un PDF** : chiffrement AES-256 par mot de passe d’ouverture.
- **Déverrouiller un PDF** : retrait du chiffrement uniquement avec le mot de passe fourni.
- **Filigrane texte** : texte, couleur, opacité et taille réglables ; appliqué à chaque page.
- **Rédaction réelle** : sélection de zones puis rasterisation de toutes les pages en copie, le texte caché étant supprimé.
- **Aplatir** : rasterisation des pages en copie pour figer le contenu.
- **Retirer les annotations** : retrait sélectif des commentaires, marques de texte, dessins, liens ou champs de formulaire.

Les mots de passe sont chiffrés pendant l’attente du traitement, masqués des réponses API et supprimés après le traitement.
Les outils de rédaction, d’aplatissement et d’annotation modifient une copie ; ils ne changent pas le document source.

## Phase 7 — Outils avancés

- **Optimiser** : réécriture sans perte et linéarisation qpdf pour accélérer l’affichage en ligne.
- **Réparer** : tentative de reconstruction des références internes avec qpdf, y compris pour un PDF marqué illisible.
- **Métadonnées** : modifier titre, auteur, sujet, mots-clés et application source.
- **Signets** : créer une table de navigation liée aux pages choisies.
- **Numérotation et en-têtes/pieds de page** : texte vectoriel avec marqueurs de numéro de page.
- **Comparer** : comparaison locale des pages avec un score de pixels différents (jusqu’à 100 pages).
- **Extraire le texte** : alias de l’outil d’extraction PDF→texte existant.
- **Rogner et redimensionner** : ajustement de la zone visible ou du format, avec conservation des proportions.
- **Niveaux de gris** : conversion serveur par Ghostscript.
- **Extraire les images** : export PNG via Poppler, dans la limite de 300 images et 500 Mo par tâche.
- **N-up et Bates** : mise en page sur feuille A4 paysage et numérotation Bates vectorielle dans le navigateur.
- **Workflows** : enchaînement enregistré de 1 à 10 étapes, exécutable sur jusqu’à 20 documents sélectionnés.
- **Traitement par lots** : lancement d’un outil sur jusqu’à 20 PDF.
- **Administration** : statistiques globales et gestion des rôles et plans, réservées aux administrateurs.

Le rognage, le redimensionnement, les métadonnées, les signets, la numérotation, les en-têtes/pieds de page,
le N-up et Bates sont exécutés dans le navigateur et enregistrés comme nouveaux documents. Les workflows et les lots
utilisent la file de traitements persistante existante. Les outils serveur nécessitent les binaires Ghostscript et Poppler.

## Utilisation sans compte et connexion Google / GitHub

- **Accueil public (`/`)** : le visiteur dépose un fichier, choisit l'outil et télécharge le résultat, sans inscription.
  Le tableau de bord des utilisateurs connectés est sur `/dashboard`.
- Une **session invité** est créée au premier fichier : 200 Mo, 50 Mo par fichier, 30 traitements par jour (réglable, voir
  `PDF_GUEST_*`). Les fichiers sont supprimés après 2 h d'inactivité par `php artisan guests:purge`, planifiée toutes les
  10 minutes : **le planificateur doit tourner** (`schedule:work` ou cron `schedule:run`).
- S'inscrire ou se connecter rattache au compte les fichiers de la session invité.
- Réservés aux comptes : dossiers, étiquettes, favoris, historique, workflows, lots et HTML vers PDF.

Pour activer la **connexion Google / GitHub**, créez une application OAuth chez chaque fournisseur, puis renseignez
`GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GITHUB_CLIENT_ID` et `GITHUB_CLIENT_SECRET` dans `backend/.env`.
Un bouton n'apparaît que si ses deux valeurs sont présentes.

| Fournisseur | Où créer l'application | Adresse de retour à déclarer |
|---|---|---|
| Google | console.cloud.google.com → API et services → Identifiants → ID client OAuth (application Web) | `{FRONTEND_URL}/api/auth/google/callback` |
| GitHub | Settings → Developer settings → OAuth Apps | `{FRONTEND_URL}/api/auth/github/callback` |

Si une adresse e-mail non vérifiée possède déjà un compte, son mot de passe est demandé une fois avant de lier les deux.

## Prérequis

- PHP 8.3+ avec les extensions `pdo_mysql`, `gd`, `fileinfo`, `zip`, `intl`, Composer 2
- Node.js 20+ et npm
- MySQL 8 : votre serveur, ou le conteneur Docker fourni
- Poppler (`pdfinfo`, `pdftoppm`, `pdftotext`, `pdfimages`) : requis pour l’inspection, les conversions texte/image et l’extraction d’images
- `qpdf` et `ghostscript` : **requis** pour les outils de la Phase 2 (sinon ils apparaissent « Indisponible »)
- Phase 5 : `libreoffice`, `ocrmypdf` et les modèles Tesseract des langues choisies (`eng`, `fra`, `swa`)

```bash
sudo apt install poppler-utils qpdf ghostscript
```

## Lancer avec Docker (tout dans un conteneur)

```bash
cp docker-compose.example.yml docker-compose.yml   # une seule fois, puis adaptez-le
docker compose up -d --build
```

Ouvrez **http://localhost:5180**. `docker-compose.yml` est ignoré par git : chaque serveur garde ses propres
réglages (domaine, `FRONTEND_URL`, etc.). Sur un serveur public, gardez `FRONTEND_MODE: build`.

## Installation (sans Docker)

```bash
# 1. Base de données : votre serveur MySQL 8 (adaptez DB_* dans backend/.env)

# 2. API
cd backend
cp .env.example .env
composer install
php artisan key:generate
php artisan migrate --seed

# 3. Interface
cd ../frontend
npm install
```

Si vous utilisez votre propre serveur MySQL, adaptez `DB_*` dans `backend/.env`, puis créez aussi la base
`advanced_pdf_test` pour les tests (ou modifiez `phpunit.xml`).

## Lancer en développement

```bash
cd backend && composer dev
```

Cette commande démarre l'API (http://127.0.0.1:8000), le worker de la file d'attente et Vite (http://localhost:5173).
Ouvrez **http://localhost:5173**. Vite relaie `/api` et `/sanctum` vers Laravel, ce qui place l'application et
l'API sur la même origine et permet l'authentification par cookie de session.

Le seeder crée deux comptes de démonstration ; leurs identifiants figurent dans
[`backend/database/seeders/DatabaseSeeder.php`](backend/database/seeders/DatabaseSeeder.php).

`composer serve` lance PHP avec `upload_max_filesize=110M` (la valeur par défaut de PHP est de 2 Mo).
La taille maximale réellement acceptée est fixée par `PDF_UPLOAD_MAX_MB` et par le plan de l'utilisateur.

## Commandes utiles

| Commande | Rôle |
|---|---|
| `php artisan pdf:doctor` | Liste les moteurs installés et le nombre d'outils qu'ils débloquent |
| `php artisan test` | Tests de l'API (MySQL, base `advanced_pdf_test`) |
| `npm run test` (frontend) | Tests unitaires de l'interface |
| `npm run build` (frontend) | Vérification des types et build de production |
| `php artisan documents:purge-trash` | Purge la corbeille (planifiée chaque jour, voir `routes/console.php`) |
| `php artisan guests:purge` | Supprime les visiteurs expirés et leurs fichiers (planifiée toutes les 10 minutes) |
| `php artisan processing:prune` | Échoue les tâches bloquées, supprime les dossiers temporaires et les tâches de plus de 90 jours (planifiée toutes les heures) |
| `php artisan schedule:work` | Exécute les tâches planifiées en développement |

## Configuration (`backend/.env`)

| Variable | Défaut | Rôle |
|---|---|---|
| `FRONTEND_URL` | `http://localhost:5173` | URL de la SPA (liens des e-mails de réinitialisation) |
| `SANCTUM_STATEFUL_DOMAINS` | `localhost:5173,…` | Origines autorisées à utiliser la session |
| `PDF_UPLOAD_MAX_MB` | `100` | Taille maximale d'un fichier, tous plans confondus |
| `PDF_QUOTA_{FREE,PREMIUM,ENTERPRISE}_MB` | 1 Go / 20 Go / 200 Go | Quotas de stockage |
| `TRUSTED_PROXIES` | `127.0.0.1,::1` | Proxys (Nginx, Vite) dont l'adresse IP transmise est acceptée ; nécessaire aux limites par visiteur |
| `PDF_GUEST_TTL_MINUTES` | `120` | Inactivité avant suppression des fichiers d'un visiteur |
| `PDF_GUEST_DAILY_TASKS`, `PDF_GUEST_SESSIONS_PER_HOUR` | `30`, `40` | Traitements par jour et par visiteur, nouvelles sessions par heure et par adresse IP |
| `PDF_TRASH_RETENTION_DAYS` | `30` | Durée de conservation dans la corbeille |
| `PDF_BIN_*` | noms sur le `PATH` | Chemins des moteurs |
| `PDF_DISABLED_TOOLS` | vide | Outils désactivés, séparés par des virgules |
| `QUEUE_CONNECTION` | `database` | Mettez `redis` en production si Redis est disponible |

## Production (notes)

- Servez la SPA buildée (`frontend/dist`) et l'API sur le même domaine, par exemple avec Nginx (`/api` et `/sanctum` vers PHP-FPM).
- Ajustez `upload_max_filesize`, `post_max_size` (PHP) et `client_max_body_size` (Nginx).
- Mettez `APP_DEBUG=false` et `SESSION_SECURE_COOKIE=true`, et lancez un worker de file d'attente supervisé (Supervisor ou systemd) ainsi que le cron `schedule:run`.
