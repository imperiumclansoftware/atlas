# ADR 0003 — Un seul rôle dans la console : administrateur

- Statut : accepté
- Date : 2026-12-01

## Contexte
Les guidelines demandent un Voter par ressource. Dans Atlas, les ressources (jeux de tuiles, générations, clés, réglages)
appartiennent à l'instance, pas à un utilisateur : il n'y a ni propriétaire ni locataire à filtrer.

## Décision
La console n'a qu'un rôle, `ROLE_ADMIN`, exigé par `access_control` sur `^/api/admin` (refus par défaut sur le reste de
`/api`). Aucun Voter tant qu'aucune ressource n'est rattachée à un compte. Le premier administrateur est créé par la page
`/installation` avec un jeton affiché dans les journaux du conteneur (repris du portail Imperium Clan).

## Conséquences
- Tout administrateur peut tout faire, y compris créer d'autres administrateurs (pas de suppression de son propre compte).
- Si des rôles plus fins apparaissent (lecture seule, gestion des clés d'un client), ajouter des Voters et des tests d'accès croisés.
