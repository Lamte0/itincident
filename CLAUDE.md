# Mémoire partagée du projet — itincident

Ce fichier est chargé automatiquement par Claude Code à chaque session, pour toute personne
qui clone le dépôt. Il remplace les explications à redonner à chaque fois.

## Règles de travail (à respecter sans qu'on le redemande)

- Répondre en français. Code, routes, statuts et messages d'API restent en français comme dans l'existant.
- Commits et PR au seul nom de l'auteur humain : aucune mention « Co-Authored-By: Claude » ni « Generated with Claude Code ».
- Messages de commit au format existant : `feat: …`, `fix: …`, en français.
- Ne committer et ne pousser que sur demande explicite.
- **Tenir ce fichier à jour** : à la fin de chaque tâche, mettre à jour la section « État d'avancement »
  (ce qui est fait, ce qui reste, décisions prises) et ajouter ici toute nouvelle consigne donnée par l'équipe.
- Quand on dit « continue », reprendre à partir de « Prochaines étapes » ci-dessous.

## Le projet

Application web de gestion des incidents informatiques pour la DGTCP (Direction Générale du Trésor
et de la Comptabilité Publique). Auteurs : Romanuis et Oscar. Dépôt : `Lamte0/itincident`
(branches `main`, `dev`, `feat/refront`).

- `backend/` — API Laravel 12, PHP ≥ 8.2, Sanctum (jetons Bearer), DomPDF, MySQL (`gestion_incidents_dgtcp`).
- `frontend/` — Vue 3 (Composition API, `<script setup>`), TypeScript, Pinia, Vue Router 4, Tailwind CSS 4,
  Heroicons, HeadlessUI, Axios, Chart.js / vue-chartjs.

`README.md` détaille l'installation et les comptes de test (mot de passe `password`, ex. `admin@dgtcp.ci`).
`PLANIFICATION_PROJET.md` est le plan initial : ses cases ne sont pas cochées et son arborescence
(Services, Policies, `IncidentValidation`) ne correspond pas au code réel — se fier au code.

## Commandes

```bash
# Backend (dans backend/)
php artisan serve                    # http://localhost:8000
php artisan migrate:fresh --seed     # réinitialise la base avec les données de test
php artisan test                     # tests PHPUnit (SQLite en mémoire)
php artisan route:list --path=api

# Frontend (dans frontend/)
npm run dev                          # http://localhost:5173
npm run build                        # type-check + build
npm run type-check
npm run test:run                     # Vitest
```

Il n'y a pas de script `npm run lint`, malgré ce qu'indique le README.
`frontend/.env` : `VITE_API_URL=http://localhost:8000/api`.

## Règles métier

Rôles : `UTILISATEUR`, `MAINTENANCIER`, `CHEF_SERVICE`, `ADMIN` (l'admin a accès à tout).

Cycle d'un incident :

```
OUVERT → AFFECTE → EN_COURS → RESOLU → EN_ATTENTE_VALIDATION → CLOTURE
```

1. L'utilisateur crée l'incident (avec images éventuelles).
2. Le chef de service l'affecte à un maintenancier.
3. Le maintenancier le prend en charge, puis le résout.
4. L'auteur valide et note la résolution (clôture), ou la rejette.

Types : `RESEAU`, `LOGICIEL`, `HARDWARE`. Priorités : `BASSE`, `MOYENNE`, `HAUTE`, `CRITIQUE`.

## Où se trouve quoi

Backend :

- `routes/api.php` — toutes les routes ; tout sauf `/register` et `/login` est sous `auth:sanctum`.
- `app/Http/Controllers/Api/` — `AuthController`, `IncidentController` (CRUD + affecter, prendre-en-charge,
  resoudre, valider, rejeter), `UserController`, `ReportController` (fiche PDF, statistiques, export).
- `app/Http/Middleware/CheckRole.php` — existe mais n'est pas appliqué dans `routes/api.php`.
- `app/Models/` — `User`, `Incident`, `IncidentImage`, `IncidentAssignment`, `IncidentStatusHistory`.
- `resources/views/pdf/` — gabarits `fiche-intervention` et `liste-incidents`.
- `tests/Feature/` — `AuthTest`, `IncidentTest`, `IncidentWorkflowTest`.

Frontend (`frontend/src/`) :

- `services/api.ts` — instance Axios ; jeton dans `localStorage`, redirection vers `/login` sur 401.
- `stores/auth.ts`, `stores/incidents.ts` — état Pinia.
- `router/index.ts` — routes protégées par `meta.roles`.
- `types/index.ts` — types partagés ; `utils/helpers.ts` — fonctions utilitaires.
- `layouts/MainLayout.vue` — barre latérale et en-tête.
- `views/` — `DashboardView`, `auth/`, `incidents/`, `affectations/`, `interventions/`, `reports/`, `admin/`.
- `__tests__/` — tests Vitest des stores et des helpers.

## État d'avancement

Mis à jour le 2026-12-21.

Fait :

- Authentification, CRUD incidents, workflow complet, gestion des utilisateurs, PDF, statistiques (API).
- Toutes les vues frontend listées ci-dessus, tableau de bord avec graphiques.
- Seeders de données de test, tests Feature backend, tests Vitest des stores.

Prochaines étapes (d'après le README, à confirmer par l'équipe) :

1. Tests unitaires et d'intégration à compléter.
2. Documentation de l'API (Swagger).
3. Déploiement.

Décisions et consignes de l'équipe :

- 2026-12-21 : les 20 premières tâches de `PLANIFICATION_PROJET.md` (sections 1.1 à 1.4, jusqu'à
  `ValidationController`) sont assignées à Emmanuel ; l'assignation est notée sur chaque ligne du fichier.
