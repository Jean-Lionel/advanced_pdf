# Advanced PDF — Design system

Direction : **outil de productivité premium**. Sobre, dense mais aéré, l'attention va au document.
Les tokens vivent dans `frontend/src/assets/main.css` (bloc `@theme` Tailwind v4) : c'est la source de vérité.

## Couleurs

| Rôle | Token | Valeur | Usage |
|---|---|---|---|
| Bleu nuit (sidebar) | `navy-900` | `#0B1430` | Fond de la sidebar, en-têtes sombres |
| | `navy-800` / `navy-700` | `#121D40` / `#1C2A55` | Survol / élément actif dans la sidebar |
| Bleu électrique (primaire) | `primary-600` | `#2453F0` | Boutons principaux, liens, focus |
| | `primary-500` / `primary-50` | `#3B6CFF` / `#EEF3FF` | Survol, fonds de sélection |
| Violet (accent) | `accent-500` | `#7C5CFF` | Marque (logo), badges « Premium », touches ponctuelles. Jamais sur un bouton d'action. |
| Fond de l'app | `canvas` | `#F5F7FB` | Arrière-plan de l'espace de travail |
| Surface | `surface` | `#FFFFFF` | Cartes, panneaux, modales |
| Bordure | `line` | `#E4E8F0` | Séparateurs, contours de cartes |
| Texte | `ink` / `ink-muted` / `ink-subtle` | `#0F172A` / `#5B6478` / `#8A93A6` | Titres, texte secondaire, métadonnées |
| Succès / Attention / Danger | `success` / `warning` / `danger` | `#12B76A` / `#F79009` / `#E5484D` | Statuts de traitement, toasts, actions destructives |

Les catégories d'outils ont chacune une teinte d'icône (Edit & Sign bleu, Organize violet, Convert orange,
Optimize vert, Security rouge, Others ardoise) : uniquement sur la pastille d'icône, jamais en fond de carte.

## Typographie

- Police : **Inter Variable** (auto-hébergée via `@fontsource-variable/inter`, aucun appel à un CDN tiers).
- Échelle : 12 (méta) · 13 (UI dense) · 14 (corps) · 16 (corps large) · 20 (titre de section) · 24 (titre de page) · 30 (accueil).
- Graisses : 400 corps, 500 UI, 600 titres. Chiffres tabulaires (`tabular-nums`) pour tailles, dates et compteurs.

## Espacements, rayons, ombres

- Grille de 4 px ; marge de page 16 px sur mobile, 24–32 px sur desktop.
- Rayons : `sm` 6 px (champs, badges) · `md` 10 px (boutons, menus) · `lg` 14 px (cartes) · `xl` 18 px (modales).
- Ombres : `shadow-card` (1 px + flou léger) au repos, `shadow-pop` pour menus et modales. Pas d'ombres lourdes.

## Composants de base

| Composant | Variantes |
|---|---|
| `AppButton` | `primary`, `secondary` (blanc bordé), `ghost`, `danger` · tailles `sm`/`md` · état `loading` |
| `AppInput` | label, aide, erreur ; focus = anneau `primary-500/30` |
| `AppModal` | titre, contenu, pied d'actions ; fermeture Échap / clic extérieur |
| `AppDropdown` | menu d'actions contextuel |
| `StatusBadge` | `uploaded`, `processing`, `completed`, `failed`, `pending` |
| `ToolCard` | icône teintée + nom + description ; état « Bientôt disponible » grisé, non cliquable |
| `EmptyState` | icône, titre, phrase, action facultative |
| Toasts | succès / erreur, coin inférieur droit, 4 s |

## Mouvement

Transitions de 150 à 200 ms (`ease-out`) sur le survol, l'ouverture des menus et le tiroir mobile. Aucune
animation décorative. Respect de `prefers-reduced-motion`.

## Responsive

- **≥ 1024 px** : sidebar fixe de 264 px.
- **< 1024 px** : sidebar en tiroir (bouton menu dans la barre du haut) ; grilles d'outils en 2 puis 1 colonne ;
  la liste des documents passe en cartes. Cibles tactiles ≥ 40 px. Aucun défilement horizontal.

## Ton

Phrases courtes, verbes d'action (« Fusionner », « Téléverser »). On dit ce qui va réellement se passer
(« compression avec perte », « signature visuelle, non certifiée »).
