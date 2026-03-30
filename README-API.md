# ElectroHome API — Documentation détaillée

## Sommaire
- [1. Authentification (auth)](#1-authentification-auth)
- [2. Commandes (Orders) — Client](#2-commandes-orders--client)
- [3. Administration (admin)](#3-administration-admin)
  - [3.1 Références](#31-références)
  - [3.2 Produits](#32-produits)
  - [3.3 Catégories](#33-catégories)
  - [3.4 Commandes (Orders) — Admin](#34-commandes-orders--admin)

---

## 1. Authentification (auth)

| Méthode | Endpoint                        | Description                                 | Auth requise |
|---------|----------------------------------|---------------------------------------------|--------------|
| POST    | /api/auth/register              | Créer un nouveau compte utilisateur         | Non          |
| POST    | /api/auth/login                 | Connexion, retourne un token                | Non          |
| POST    | /api/auth/password/forgot       | Envoie un email de réinitialisation         | Non          |
| POST    | /api/auth/password/reset        | Réinitialise le mot de passe                | Non          |
| GET     | /api/auth/me                    | Infos du compte connecté                    | Oui          |
| POST    | /api/auth/logout                | Déconnexion (invalide le token)             | Oui          |

**Détails** :
- Les routes protégées nécessitent le header `Authorization: Bearer {token}`.
- Le token est obtenu via `/api/auth/login`.

---

## 2. Commandes (Orders) — Client

| Méthode | Endpoint                | Description                        | Auth requise |
|---------|-------------------------|------------------------------------|--------------|
| GET     | /api/orders             | Liste des commandes de l’utilisateur | Oui        |
| POST    | /api/orders             | Créer une nouvelle commande        | Oui          |
| GET     | /api/orders/{order}     | Détail d’une commande              | Oui          |
| DELETE  | /api/orders/{order}     | Annuler une commande               | Oui          |

**Détails** :
- Les commandes sont liées à l’utilisateur connecté.
- Le body de création de commande doit contenir les produits, l’adresse de livraison, etc.

---

## 3. Administration (admin)

Toutes les routes admin nécessitent :
- Authentification (`Authorization: Bearer {admin_token}`)
- Rôle administrateur

### 3.1 Références

| Méthode | Endpoint                | Description                        |
|---------|-------------------------|------------------------------------|
| GET     | /api/admin/references   | Marques et catégories (pour selects)|

### 3.2 Produits

| Méthode | Endpoint                        | Description                |
|---------|----------------------------------|----------------------------|
| GET     | /api/admin/products              | Liste paginée des produits |
| POST    | /api/admin/products              | Créer un produit           |
| GET     | /api/admin/products/{product}    | Détail d’un produit        |
| PUT     | /api/admin/products/{product}    | Modifier un produit        |
| PATCH   | /api/admin/products/{product}    | Modifier un produit        |
| DELETE  | /api/admin/products/{product}    | Supprimer un produit       |

### 3.3 Catégories

| Méthode | Endpoint                                 | Description                |
|---------|------------------------------------------|----------------------------|
| GET     | /api/admin/categories                    | Liste des catégories       |
| POST    | /api/admin/categories                    | Créer une catégorie        |
| PATCH   | /api/admin/categories/{category}/toggle  | Activer/désactiver         |
| PUT     | /api/admin/categories/{category}         | Modifier une catégorie     |
| PATCH   | /api/admin/categories/{category}         | Modifier une catégorie     |
| DELETE  | /api/admin/categories/{category}         | Supprimer une catégorie    |

### 3.4 Commandes (Orders) — Admin

| Méthode | Endpoint                                         | Description                        |
|---------|--------------------------------------------------|------------------------------------|
| GET     | /api/admin/orders                                 | Liste paginée des commandes        |
| GET     | /api/admin/orders/{order}                         | Détail complet d’une commande      |
| PATCH   | /api/admin/orders/{order}/status                  | Changer le statut d’une commande   |
| PATCH   | /api/admin/orders/{order}/notes                   | Ajouter/modifier une note interne  |
| GET     | /api/admin/orders/stats                           | Statistiques sur les commandes     |
| GET     | /api/admin/orders/export                          | Exporter les commandes (CSV)       |

**Détails** :
- Les endpoints admin permettent la gestion avancée des commandes, produits, catégories, et l’accès aux statistiques.
- Les statuts de commande peuvent être modifiés (ex : confirmé, expédié, livré, annulé, etc.).
- L’export CSV permet de récupérer les commandes pour analyse externe.

---

## Exemples de requêtes (Postman)

### Authentification
```json
POST /api/auth/login
{
  "email": "admin@example.com",
  "password": "motdepasse"
}
```

### Créer une commande (client)
```json
POST /api/orders
{
  "items": [
    { "product_id": 1, "quantity": 2 }
  ],
  "shipping_address_id": 3,
  "delivery_method_id": 1
}
```

### Changer le statut d’une commande (admin)
```json
PATCH /api/admin/orders/10/status
{
  "status": "shipped",
  "note": "Expédiée le 30/03/2026"
}
```

---

## Sécurité
- Toutes les routes sensibles nécessitent un token d’authentification.
- Les routes admin nécessitent le rôle administrateur.

## Remarques
- Les endpoints peuvent retourner des erreurs de validation (code 422) ou d’authentification (401/403).
- Les réponses sont généralement au format JSON avec un champ `status` et les données dans `data`.

---

Pour plus de détails sur chaque endpoint (body attendu, réponses, erreurs), consulte le code source des contrôleurs ou demande un exemple précis.
