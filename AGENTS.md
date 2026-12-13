# technas/accounts (PHP) : règles pour un agent de code

Consignes pour un assistant de code. Appliquez-les dans l'application de l'utilisateur, pas dans ce dépôt. Le README détaille chaque appel.

Ce paquet gère **les comptes des utilisateurs d'une app** depuis son serveur : retrouver ou créer le compte d'un numéro ou d'un e-mail, vérifier un jeton, lire les comptes, donner des rôles, bloquer un compte. C'est le paquet mince, pour les comptes seuls. Il faut aussi encaisser ou autre chose ? Prenez le paquet complet [`technas/technas`](https://github.com/Technas-Organization/technas-php) (paiements et comptes ; il a son propre AGENTS.md).

## Avant de commencer

1. PHP 8.1+ (Laravel, Symfony, PHP nu), `ext-curl` et `ext-json`. Le secret ne sort jamais du serveur.
2. `TECHNAS_SECRET` doit exister dans l'environnement serveur ou dans `.env`, et commencer par `tps_test_`. S'il manque, demandez-le à l'utilisateur. **N'en inventez pas, ne l'affichez pas, ne le loggez pas, ne le commitez pas.** Vérifiez que `.env` est ignoré par git. (`TECHNAS_PAY_SECRET`, l'ancien nom, est encore lu.)
3. La connexion doit être **ouverte dans la Console Technas** (l'app, puis Utilisateurs › Connexion), pour le bac à sable d'abord. Sinon chaque appel répond `accounts_not_enabled` : demandez à l'utilisateur de l'ouvrir, ne contournez pas.
4. Installez : `composer config repositories.technas-accounts vcs https://github.com/Technas-Organization/technas-accounts-php` puis `composer require technas/accounts:^0.1`.

```php
use Technas\Accounts\TechnasAccounts;
use Technas\Accounts\TechnasException;

$accounts = new TechnasAccounts();   // lit TECHNAS_SECRET
```

`$accounts->isTestMode()` dit si le secret est celui du bac à sable.

## Quel appel pour quoi

| Besoin | Appel |
|---|---|
| Retrouver ou créer le compte d'un numéro que VOTRE app vient de vérifier | `$accounts->users->resolve(phone: '+22890123456', proof: 'verified')` → `$user['id']`, `$user['created']` |
| Retrouver ou créer le compte d'un e-mail | `$accounts->users->resolve(email: 'awa@exemple.com')` |
| Savoir si un jeton reçu est celui d'un utilisateur de l'app, encore valide | `$accounts->tokens->verify($token)` → `$check['valid']`, `$check['reason']`, `$check['user_id']`, `$check['phone']`, `$check['roles']` (les réponses sont des tableaux) |
| Lire un utilisateur (avec ses rôles) | `$accounts->users->get($userId)` |
| Lister ou chercher des utilisateurs | `$accounts->users->list(search: 'awa', page: 0, pageSize: 25)` (50 par page au plus) |
| Déclarer les rôles que connaît l'app | `$accounts->roles->declare(['admin', 'staff'])` ; `$accounts->roles->list()` les relit |
| Donner à un utilisateur exactement ces rôles | `$accounts->users->setRoles($userId, ['staff'])` |
| Bloquer ou rendre la connexion d'un compte | `$accounts->users->disable($userId)`, `$accounts->users->enable($userId)` |
| Déconnecter un utilisateur partout | `$accounts->users->revokeSessions($userId)` |
| Brancher la connexion dans l'app (OpenID Connect, PKCE) | `$accounts->config()` : émetteur, identifiant de client, adresse de découverte |

## Recettes : partir du besoin

Tout marche en test avec un secret `tps_test_`, une fois la connexion ouverte dans la Console : il ne lit et n'écrit que les utilisateurs du bac à sable.

### 1. Connecter une personne par son numéro

Votre app sait déjà que ce numéro est le sien (elle a reçu son message WhatsApp, ou vérifié un code qu'elle a envoyé elle-même) : `resolve` avec la preuve `verified` rend son compte, créé s'il n'existait pas. **Ne passez jamais `verified` pour un numéro que l'app n'a pas vérifié** : c'est donner le compte d'un autre. Ce paquet n'envoie aucun code de vérification. Sans preuve, un numéro est refusé (`phone_proof_required`) ; un e-mail, lui, peut être résolu sans preuve.

### 2. Protéger une route de l'API

L'app envoie `Authorization: Bearer <jeton d'accès>`. Vérifiez-le à chaque requête ; `verify` ne lève jamais pour un mauvais jeton, il rend `valid` faux et une raison (`expired`, `malformed`, `rejected`). Ne décodez pas le jeton vous-même pour croire ce qu'il contient.

```php
<?php
use Technas\Accounts\TechnasAccounts;

/** Rend l'identifiant de l'utilisateur, ou null : la route répond alors 401. */
function utilisateurDe(TechnasAccounts $accounts): ?string
{
    $entete = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (!str_starts_with($entete, 'Bearer ')) {
        return null;
    }
    $check = $accounts->tokens->verify(substr($entete, 7));
    return $check['valid'] ? $check['user_id'] : null;
}
```

### 3. Donner des rôles

Déclarez les rôles une fois (au déploiement) : déclarer n'en retire jamais. Puis posez sur l'utilisateur **exactement** la liste voulue : elle remplace l'ancienne. Un rôle jamais déclaré est refusé (`unknown_role`). Les rôles arrivent dans le **prochain** jeton de l'utilisateur ; pour ne pas attendre, déconnectez-le partout.

### 4. Bloquer un compte

Bloquer déconnecte l'utilisateur partout et refuse sa connexion ; rien n'est supprimé, et le compte se rend. **Ce paquet n'a aucun appel pour supprimer un compte ni pour lire ou changer un mot de passe** : ne l'inventez pas, dites-le à l'utilisateur.

### 5. Brancher l'écran de connexion

`config()` rend ce que l'app branche dans sa bibliothèque OpenID Connect (flux avec PKCE, sans secret côté app). Dans une app Flutter : [`technas_flutter_auth`](https://github.com/Technas-Organization/technas-flutter-auth). Le secret `tps_…`, lui, ne quitte jamais le serveur.

## Erreurs

Tout échec est une `TechnasException` : testez son `code`, jamais le message. `$e->isRetryable()` vrai : refaites le même appel plus tard.

| `code` | Statut | Que faire |
|---|---|---|
| `invalid_secret` | 0 | Levée avant tout appel : `TECHNAS_SECRET` absent ou mal copié. Demandez à l'utilisateur de le vérifier |
| `invalid_request` | 0 ou 422 | Le plus souvent levée avant tout appel : un argument est faux (identifiant mal formé, numéro ET e-mail à la fois, page trop grande) |
| `invalid_api_key` | 401 | Clé révoquée ou d'un autre environnement : l'utilisateur en crée une dans la Console |
| `accounts_not_enabled` | 404 | La connexion n'est pas ouverte pour cet environnement : Console › Utilisateurs › Connexion |
| `user_not_found` | 404 | Aucun utilisateur de cet identifiant dans cette app et ce mode (test/réel) |
| `phone_proof_required` | 422 | Un numéro ne s'enregistre que vérifié par l'app |
| `unknown_role` | 422 | Déclarer le rôle d'abord |
| `conflict` | 409 | Plusieurs comptes correspondent, ou l'identifiant est à un autre compte : lire les utilisateurs par une recherche, ne pas forcer |
| `rate_limited` | 429 | Ralentir, réessayer |
| `unavailable` | 503 ou 0 | Panne passagère : refaire le même appel |

## Passer en réel

Remplacez seulement le secret par `tps_live_…`, après avoir ouvert la connexion de la production dans la Console. Les utilisateurs du bac à sable n'existent pas en production. Bloquer un compte, changer ses rôles ou le déconnecter touche alors de vraies personnes : **seulement avec l'accord explicite de l'utilisateur**.
