import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { map, switchMap, of } from 'rxjs';
import { AtlasApi } from './api';
import { AuthService } from './auth.service';

/**
 * Guard d'ERGONOMIE uniquement : il évite d'afficher un écran inutilisable.
 * Il ne protège rien — chaque endpoint est protégé côté Symfony (access_control ROLE_ADMIN).
 * Instance neuve (aucun compte) : envoie vers l'installation.
 */
export const authGuard: CanActivateFn = () => {
  const auth = inject(AuthService);
  const api = inject(AtlasApi);
  const router = inject(Router);

  if (auth.isAuthenticated()) {
    return true;
  }
  return auth.refresh().pipe(
    switchMap((user) => (user ? of(true) : api.setupRequired().pipe(map((required) => router.createUrlTree([required ? '/installation' : '/connexion']))))),
  );
};
