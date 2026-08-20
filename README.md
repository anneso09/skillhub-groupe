# SkillHub – Documentation technique

## 1. Présentation du projet

SkillHub est une plateforme de formation permettant notamment de consulter les formations, de s'inscrire à une formation et de gérer les contenus selon le rôle de l'utilisateur.

Dans la version réalisée pour l'examen, l'application a été organisée autour de plusieurs services :

- **Frontend** : interface utilisateur de SkillHub.
- **Backend Laravel** : API métier et gestion des formations, inscriptions et règles métier.
- **Microservice Spring Boot SSO** : service central d'authentification et de validation des JWT.
- **MySQL** : base de données principale utilisée par Laravel et le microservice selon leurs besoins.
- **MongoDB** : stockage utilisé pour les logs/événements nécessitant une base documentaire.

L'objectif de cette architecture est de séparer la responsabilité d'authentification du reste de la logique métier.

---

## 2. Architecture microservices

L'architecture peut être représentée ainsi :

```text
                    ┌──────────────────┐
                    │     Frontend     │
                    │   SkillHub Web   │
                    └────────┬─────────┘
                             │ HTTP + JWT
                             ▼
                    ┌──────────────────┐
                    │ Backend Laravel  │
                    │ API métier       │
                    └───────┬─────┬────┘
                            │     │
                 validation│     │ données métier
                    JWT     │     │
                            ▼     ▼
                  ┌────────────┐ ┌──────────┐
                  │ Spring Boot│ │  MySQL   │
                  │ SSO / JWT  │ └──────────┘
                  └────────────┘
                       │
                       ▼
                 Validation du JWT

                       + MongoDB
                    pour les logs
```

Le backend Laravel reste responsable de la logique métier tandis que Spring Boot est responsable de l'authentification SSO.

---

# 3. Authentification SSO

## 3.1 Principe

L'authentification est déléguée au microservice Spring Boot.

Le flux est le suivant :

1. L'utilisateur envoie ses identifiants à `POST /api/auth/login` sur Spring Boot.
2. Spring Boot vérifie les identifiants.
3. En cas de succès, Spring Boot génère un **JWT**.
4. Le client conserve le JWT et l'envoie ensuite dans le header :

```http
Authorization: Bearer <JWT>
```

5. Lorsqu'une route Laravel protégée est appelée, `JwtVerifyMiddleware` récupère le token.
6. Laravel transmet le token au microservice Spring Boot via :

```http
POST /api/auth/validate
```

7. Spring Boot vérifie la signature et l'expiration du JWT.
8. Si le token est valide, les informations utilisateur (`email`, `role`, `userId`) sont transmises à Laravel.
9. Laravel autorise alors l'accès à la route protégée.

Cette approche évite que Laravel ait à gérer directement la génération et la validation des tokens.

## 3.2 Middleware Laravel

Le middleware `JwtVerifyMiddleware` :

- vérifie la présence du header `Authorization`;
- extrait le token Bearer;
- appelle le microservice Spring Boot;
- bloque la requête avec `401` si le token est invalide ou expiré;
- renvoie `503` si le service d'authentification est indisponible;
- injecte les informations de l'utilisateur dans la requête Laravel.

Exemple de route protégée :

```php
Route::middleware('jwt.verify')->group(function () {
    Route::get('/profile', [AuthController::class, 'profile']);
});
```

Certaines routes utilisent en plus un middleware de rôle, par exemple :

```php
Route::middleware(['jwt.verify', 'role:apprenant'])
```

## 3.3 Gestion du JWT

Le JWT est généré par Spring Boot et contient notamment des informations permettant d'identifier l'utilisateur et son rôle.

La clé utilisée pour signer les JWT est configurée avec :

```properties
jwt.secret=${JWT_SECRET}
```

En environnement Docker, la valeur est fournie par une variable d'environnement afin de ne pas stocker le secret directement dans le code de production.

---

# 4. Règle métier Q1 – Désinscription après inactivité

Une règle métier supplémentaire a été implémentée afin de désinscrire automatiquement les apprenants qui restent inactifs pendant plus de **30 jours**.

## 4.1 Détection de l'activité

Un champ `last_activity_at` a été ajouté à la table des inscriptions (`enrollments`).

Il permet de conserver la date de dernière activité de l'apprenant pour une inscription donnée.

Lorsqu'un apprenant consulte une formation, cette date est mise à jour.

Cela permet ensuite de déterminer si l'inscription est devenue inactive.

## 4.2 Commande Artisan

Une commande Laravel dédiée a été créée :

```bash
php artisan app:desinscription-inactivite
```

La commande recherche les inscriptions dont la dernière activité est antérieure à la limite de 30 jours et procède à leur désinscription.

Le principe de détection est :

```text
date actuelle - 30 jours
        │
        ▼
last_activity_at < date limite ?
        │
   ┌────┴────┐
   │         │
  oui       non
   │         │
   ▼         ▼
désinscription
             aucune action
```

Des tests Feature ont également été ajoutés pour vérifier le comportement de cette règle métier.

---

# 5. Installation et lancement

## Prérequis

- Docker Desktop
- Git
- Docker Compose

## Récupération du projet

```bash
git clone <URL_DU_DEPOT>
cd skillhub-groupe
```

## Configuration

Copier le fichier d'exemple :

```bash
cp .env.example .env
```

Puis adapter les valeurs nécessaires à l'environnement local.

> Ne jamais mettre les vraies clés, mots de passe ou tokens dans Git.

## Lancement du stack

```bash
docker compose up --build
```

Pour vérifier l'état des services :

```bash
docker compose ps
```

Pour consulter les logs du microservice SSO :

```bash
docker compose logs --tail=30 skillhub-auth
```

Le microservice Spring Boot doit être disponible sur le port `8080` et l'API Laravel sur le port `8000` dans l'environnement Docker utilisé pour l'examen.

---

# 6. Vérification de l'authentification

Exemple de connexion au microservice Spring Boot :

```bash
curl -X POST http://localhost:8080/api/auth/login \
  -H "Content-Type: application/json" \
  -d '{"email":"test@example.com","password":"password1234"}'
```

La réponse contient notamment :

```json
{
  "accessToken": "<JWT>",
  "role": "apprenant",
  "email": "test@example.com"
}
```

Le JWT peut ensuite être utilisé pour accéder à une route Laravel protégée :

```bash
curl -i http://localhost:8000/api/profile \
  -H "Authorization: Bearer <JWT>"
```

Une réponse `200 OK` confirme que le JWT a été accepté par Spring Boot et que Laravel a autorisé la requête.

---

# 7. Docker

Docker permet de reproduire un environnement cohérent pour les différents composants de SkillHub.

Les principaux services utilisés sont :

| Service | Rôle |
|---|---|
| `skillhub-frontend` | Interface web |
| `skillhub-backend` | API Laravel |
| `skillhub-auth` | Authentification SSO Spring Boot |
| `skillhub-db` | Base MySQL |
| `skillhub-mongodb` | Base MongoDB / logs |

Les Dockerfiles permettent de construire les images applicatives et `docker-compose.yml` orchestre les différents conteneurs.

L'intérêt est de pouvoir démarrer l'ensemble du stack avec une commande :

```bash
docker compose up --build
```

---

# 8. GitHub Actions et CI/CD

Une pipeline GitHub Actions est présente dans :

```text
.github/workflows/ci.yml
```

Elle prévoit notamment :

- récupération du code;
- installation des dépendances frontend;
- lint du frontend;
- analyse SonarCloud;
- installation des dépendances PHP;
- exécution des tests Laravel;
- construction des images Docker;
- publication des images Docker Hub sur la branche `main` lorsque les conditions de la pipeline sont remplies.

Cette automatisation permet de vérifier régulièrement que le projet reste installable, testable et constructible.

---

# 9. SonarCloud

SonarCloud est utilisé pour analyser automatiquement la qualité du code.

La configuration du frontend se trouve dans :

```text
skillhub-frontend/sonar-project.properties
```

Elle définit notamment :

```properties
sonar.projectKey=skillhub-groupe_skillhub-project-key
sonar.organization=skillhub-groupe
sonar.sources=src
sonar.exclusions=**/node_modules/**, **/dist/**
sonar.javascript.lcov.reportPaths=coverage/lcov.info
```

L'analyse est appelée depuis GitHub Actions avec le secret :

```text
SONAR_TOKEN
```

Le token n'est pas écrit directement dans le dépôt.

---

# 10. Variables d'environnement

Les variables sensibles et les paramètres dépendant de l'environnement doivent être fournis par des variables d'environnement.

Le fichier `.env.example` fourni avec le projet sert uniquement de modèle.

Variables principales :

### Laravel

- `APP_KEY`
- `APP_ENV`
- `APP_URL`
- `DB_CONNECTION`
- `DB_HOST`
- `DB_PORT`
- `DB_DATABASE`
- `DB_USERNAME`
- `DB_PASSWORD`
- `MONGO_URI`
- `MONGODB_DATABASE`
- `AUTH_SERVICE_URL`
- `JWT_SECRET`

### Spring Boot

- `APP_MASTER_KEY`
- `JWT_SECRET`

### CI/CD

Les secrets GitHub Actions utilisés par la pipeline sont stockés dans les **GitHub Secrets**, notamment :

- `SONAR_TOKEN`
- `APP_KEY`
- `JWT_SECRET`
- `DOCKER_USERNAME`
- `DOCKER_TOKEN`

---

# 11. Utilisation de l'IA

L'IA a été utilisée comme **outil d'assistance au développement**, et non comme remplacement du travail de conception et de vérification.

Elle a principalement servi à :

- aider à comprendre et diagnostiquer des erreurs Laravel, Docker et Spring Boot;
- proposer des pistes de correction lors du débogage;
- aider à formuler et structurer certains tests;
- vérifier la compréhension du fonctionnement de JWT, du middleware et de Docker Compose;
- aider à structurer la documentation technique et le README;
- reformuler certains commentaires et explications techniques.

Les choix d'architecture, l'intégration des composants, les tests et les vérifications ont ensuite été réalisés et contrôlés dans l'environnement du projet.

---

# 12. Synthèse

La version réalisée de SkillHub met donc en place :

- une architecture séparant le backend Laravel et le service SSO Spring Boot;
- une authentification basée sur JWT;
- une validation centralisée du token par Spring Boot;
- des routes Laravel protégées par middleware;
- une règle métier de désinscription automatique après 30 jours d'inactivité;
- un suivi de l'activité avec `last_activity_at`;
- une commande Artisan dédiée;
- une orchestration Docker des services;
- une pipeline GitHub Actions;
- une analyse de qualité SonarCloud;
- une configuration par variables d'environnement.

L'ensemble permet d'obtenir une application plus modulaire, reproductible et plus facile à maintenir.
