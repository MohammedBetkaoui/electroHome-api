# ElectroHome API - Documentation

Documentation des endpoints exposes par l'API Laravel d'ElectroHome.

Base URL locale:

```text
http://localhost:8000/api
```

## Sommaire

- [1. Format general](#1-format-general)
- [2. Authentification](#2-authentification)
- [3. Catalogue public](#3-catalogue-public)
- [4. Checkout](#4-checkout)
- [5. Commandes client](#5-commandes-client)
- [6. Administration](#6-administration)
- [7. Codes de reponse](#7-codes-de-reponse)
- [8. Exemples de requetes](#8-exemples-de-requetes)

---

## 1. Format general

### Authentification

Les routes protegees utilisent Sanctum et attendent le header suivant :

```http
Authorization: Bearer {token}
```

### Format des reponses

Succes :

```json
{
  "status": "success",
  "data": {}
}
```

Succes avec pagination :

```json
{
  "status": "success",
  "data": [],
  "meta": {
    "total": 0,
    "current_page": 1,
    "last_page": 1
  }
}
```

Erreur metier ou validation :

```json
{
  "status": "error",
  "message": "Donnees invalides.",
  "errors": {
    "field": [
      "Message d'erreur"
    ]
  }
}
```

---

## 2. Authentification

| Methode | Endpoint | Description | Auth requise |
|---|---|---|---|
| POST | `/api/auth/register` | Creer un compte utilisateur | Non |
| POST | `/api/auth/login` | Se connecter et recevoir un token | Non |
| POST | `/api/auth/password/forgot` | Demander un lien de reinitialisation | Non |
| POST | `/api/auth/password/reset` | Reinitialiser le mot de passe | Non |
| GET | `/api/auth/me` | Recuperer l'utilisateur connecte | Oui |
| POST | `/api/auth/logout` | Deconnecter l'utilisateur | Oui |

---

## 3. Catalogue public

Ces routes sont utilisees par le frontend pour la page d'accueil et la fiche produit.

| Methode | Endpoint | Description | Auth requise |
|---|---|---|---|
| GET | `/api/products` | Lister les produits actifs | Non |
| GET | `/api/products/{product}` | Recuperer un produit par `id` ou `slug` | Non |

### GET `/api/products`

Parametres de requete :

- `limit` optionnel, entier, max `24`
- si `limit` est omis ou vaut `0`, tous les produits actifs sont retournes

Champs retournes par produit :

- `id`
- `slug`
- `name`
- `brand`
- `category`
- `categorySlug`
- `price`
- `oldPrice`
- `stock`
- `image`
- `images`
- `energy`
- `specs`
- `description`
- `createdAt`

Exemple :

```json
{
  "status": "success",
  "data": [
    {
      "id": 12,
      "slug": "refrigerateur-samsung-rt38",
      "name": "Refrigerateur Samsung RT38",
      "brand": "Samsung",
      "category": "Refrigerateurs",
      "categorySlug": "refrigerateurs",
      "price": 89900,
      "oldPrice": 95900,
      "stock": 7,
      "image": "http://localhost:8000/storage/products/rt38.jpg",
      "images": [
        "http://localhost:8000/storage/products/rt38.jpg"
      ],
      "energy": "A+",
      "specs": {
        "capacite": "380L"
      },
      "description": "Modele no frost.",
      "createdAt": "2026-03-30"
    }
  ]
}
```

### GET `/api/products/{product}`

`{product}` accepte :

- l'identifiant numerique du produit
- le `slug` du produit

Le format de reponse est le meme qu'un element de la liste.

---

## 4. Checkout

Ces routes servent a alimenter le panier, le recapitulatif de commande et le checkout cote frontend.

| Methode | Endpoint | Description | Auth requise |
|---|---|---|---|
| GET | `/api/checkout/options` | Recuperer les modes de livraison, regles et paiements disponibles | Non |
| POST | `/api/checkout/preview` | Calculer un recapitulatif de commande sans creer la commande | Non |
| GET | `/api/checkout/addresses` | Recuperer les adresses du client connecte | Oui |

### GET `/api/checkout/options`

Retourne :

- `delivery_methods`
- `delivery_rules`
- `payment_methods`

Important :

- le seul mode de paiement disponible actuellement est `cash_on_delivery`
- aucun paiement en ligne n'est implemente

Exemple :

```json
{
  "status": "success",
  "data": {
    "delivery_methods": [
      {
        "id": 1,
        "name": "standard",
        "label": "Livraison standard",
        "description": "Livraison sous 2 a 5 jours",
        "price": 4000,
        "delay_min": 2,
        "delay_max": 5
      }
    ],
    "delivery_rules": {
      "free_threshold": 70000,
      "standard_fee": 4000
    },
    "payment_methods": [
      {
        "value": "cash_on_delivery",
        "label": "Paiement a la livraison",
        "description": "Vous payez en especes a la reception de votre commande."
      }
    ]
  }
}
```

### POST `/api/checkout/preview`

Permet de :

- verifier les produits et les quantites
- verifier le stock
- verifier la methode de livraison
- appliquer un code promo si fourni
- calculer `subtotal`, `delivery_cost`, `discount_amount` et `total_ttc`

Body attendu :

```json
{
  "delivery_method_id": 1,
  "items": [
    { "product_id": 1, "quantity": 2 },
    { "product_id": 7, "quantity": 1 }
  ],
  "promo_code": "RAMADAN10"
}
```

Reponse :

```json
{
  "status": "success",
  "data": {
    "items_count": 3,
    "subtotal": 125000,
    "delivery_cost": 0,
    "discount_amount": 10000,
    "total_ttc": 115000,
    "promo_code": "RAMADAN10",
    "delivery_method": {
      "id": 1,
      "name": "standard",
      "label": "Livraison standard",
      "description": "Livraison sous 2 a 5 jours",
      "delay_min": 2,
      "delay_max": 5
    }
  }
}
```

### GET `/api/checkout/addresses`

Retourne les adresses de livraison du client connecte.

Exemple :

```json
{
  "status": "success",
  "data": [
    {
      "id": 3,
      "first_name": "Sara",
      "last_name": "Benali",
      "full_name": "Sara Benali",
      "address": "Cite 120 logements",
      "postal_code": "16000",
      "city": "Alger",
      "wilaya_id": 16,
      "phone": "0555000000",
      "is_default": true
    }
  ]
}
```

---

## 5. Commandes client

Ces routes pilotent tout le cycle de commande cote client.

| Methode | Endpoint | Description | Auth requise |
|---|---|---|---|
| GET | `/api/orders` | Lister les commandes du client connecte | Oui |
| POST | `/api/orders` | Creer une commande | Oui |
| GET | `/api/orders/{order}` | Recuperer le detail d'une commande | Oui |
| DELETE | `/api/orders/{order}` | Annuler une commande si elle est annulable | Oui |

### GET `/api/orders`

Retourne une liste paginee des commandes du client.

Chaque commande contient :

- `id`
- `order_number`
- `items_count`
- `total_ttc`
- `status`
- `payment_status`
- `delivery_label`
- `city`
- `created_at`

### GET `/api/orders/{order}`

Retourne le detail complet d'une commande :

- informations generales
- adresse de livraison
- methode de livraison
- articles commandes
- historique des statuts
- `can_cancel`

### POST `/api/orders`

Permet de creer une commande a partir du panier.

Contraintes principales :

- l'utilisateur doit etre connecte
- `payment_method` doit etre `cash_on_delivery`
- il faut fournir soit `shipping_address_id`, soit un objet `address`
- les produits doivent exister, etre actifs et avoir suffisamment de stock

Body attendu :

```json
{
  "shipping_address_id": 3,
  "delivery_method_id": 1,
  "items": [
    { "product_id": 1, "quantity": 2 }
  ],
  "promo_code": "RAMADAN10",
  "payment_method": "cash_on_delivery",
  "notes": "Merci d'appeler avant la livraison"
}
```

Alternative avec creation d'adresse a la volee :

```json
{
  "address": {
    "first_name": "Sara",
    "last_name": "Benali",
    "address": "Cite 120 logements",
    "city": "Alger",
    "phone": "0555000000",
    "postal_code": "16000",
    "wilaya_id": 16,
    "save": true
  },
  "delivery_method_id": 1,
  "items": [
    { "product_id": 1, "quantity": 2 }
  ],
  "payment_method": "cash_on_delivery"
}
```

Reponse en succes :

```json
{
  "status": "success",
  "message": "Commande passee avec succes.",
  "data": {
    "order_id": 44,
    "order_number": "CMD-20260331-0044",
    "total_ttc": 115000,
    "estimated_delivery": "2026-04-03",
    "status": "pending"
  }
}
```

Effets metier :

- creation de la commande et des lignes de commande
- decrement du stock produit
- passage du produit a `outofstock` si le stock tombe a zero
- increment du compteur d'utilisation du code promo
- ajout d'une entree dans l'historique des statuts

### DELETE `/api/orders/{order}`

Annule une commande si elle est encore annulable.

Effets metier :

- le statut passe a `cancelled`
- le stock des produits est restitue
- une entree `cancelled` est ajoutee dans l'historique

Erreurs possibles :

- `404` si la commande n'appartient pas au client
- `422` si la commande ne peut plus etre annulee

---

## 6. Administration

Toutes les routes admin necessitent :

- un token valide
- le middleware `admin`

### References

| Methode | Endpoint | Description |
|---|---|---|
| GET | `/api/admin/references` | Recuperer les marques et categories pour les selects |

### Produits

| Methode | Endpoint | Description |
|---|---|---|
| GET | `/api/admin/products` | Lister les produits |
| POST | `/api/admin/products` | Creer un produit |
| GET | `/api/admin/products/{product}` | Voir le detail d'un produit |
| PUT | `/api/admin/products/{product}` | Modifier un produit |
| PATCH | `/api/admin/products/{product}` | Modifier un produit |
| DELETE | `/api/admin/products/{product}` | Supprimer un produit |

### Categories

| Methode | Endpoint | Description |
|---|---|---|
| GET | `/api/admin/categories` | Lister les categories |
| POST | `/api/admin/categories` | Creer une categorie |
| PATCH | `/api/admin/categories/{category}/toggle` | Activer ou desactiver une categorie |
| PUT | `/api/admin/categories/{category}` | Modifier une categorie |
| PATCH | `/api/admin/categories/{category}` | Modifier une categorie |
| DELETE | `/api/admin/categories/{category}` | Supprimer une categorie |

### Commandes admin

| Methode | Endpoint | Description |
|---|---|---|
| GET | `/api/admin/orders` | Lister les commandes |
| GET | `/api/admin/orders/stats` | Recuperer les statistiques des commandes |
| GET | `/api/admin/orders/export` | Exporter les commandes en CSV |
| GET | `/api/admin/orders/{order}` | Recuperer le detail complet d'une commande |
| PATCH | `/api/admin/orders/{order}/status` | Changer le statut d'une commande |
| PATCH | `/api/admin/orders/{order}/notes` | Ajouter ou modifier une note interne |

---

## 7. Codes de reponse

| Code | Signification |
|---|---|
| `200` | Requete traitee avec succes |
| `201` | Ressource creee avec succes |
| `401` | Utilisateur non authentifie |
| `403` | Acces interdit |
| `404` | Ressource introuvable |
| `422` | Erreur de validation ou regle metier |
| `500` | Erreur serveur |

---

## 8. Exemples de requetes

### Login

```json
POST /api/auth/login
{
  "email": "client@example.com",
  "password": "motdepasse"
}
```

### Recuperer les produits de la home

```http
GET /api/products?limit=8
```

### Previsualiser une commande

```json
POST /api/checkout/preview
{
  "delivery_method_id": 1,
  "items": [
    { "product_id": 1, "quantity": 2 }
  ],
  "promo_code": "RAMADAN10"
}
```

### Creer une commande

```json
POST /api/orders
{
  "shipping_address_id": 3,
  "delivery_method_id": 1,
  "items": [
    { "product_id": 1, "quantity": 2 }
  ],
  "payment_method": "cash_on_delivery"
}
```

### Changer le statut d'une commande cote admin

```json
PATCH /api/admin/orders/10/status
{
  "status": "shipped",
  "note": "Expediee le 31/03/2026"
}
```

---

## Remarques

- Le frontend consomme maintenant les produits reels de la base via `/api/products`.
- Le panier utilise `/api/checkout/options` et `/api/checkout/preview` pour calculer les totaux.
- La page compte client utilise `/api/orders` et `/api/checkout/addresses`.
- Le checkout et la creation de commande sont limites au paiement `cash_on_delivery`.
