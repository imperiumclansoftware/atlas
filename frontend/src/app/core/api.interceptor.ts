import { HttpErrorResponse, HttpInterceptorFn } from '@angular/common/http';
import { inject } from '@angular/core';
import { Router } from '@angular/router';
import { catchError, throwError } from 'rxjs';

/** Préfixe des appels API, RELATIF à la balise <base> : la console fonctionne aussi sous un sous-chemin (ATLAS_BASE_PATH). */
export const API_PREFIX = 'api/';

/**
 * - n'envoie les credentials (cookie de session) qu'à l'API, jamais à un domaine tiers ;
 * - redirige vers la connexion sur 401 (session expirée).
 * Aucun jeton n'est lu ni stocké côté client : l'authentification repose sur le cookie HttpOnly.
 */
export const apiInterceptor: HttpInterceptorFn = (req, next) => {
  if (!req.url.startsWith(API_PREFIX)) {
    return next(req);
  }

  const router = inject(Router);

  return next(req.clone({ withCredentials: true })).pipe(
    catchError((error: unknown) => {
      if (error instanceof HttpErrorResponse && error.status === 401 && !req.url.startsWith(`${API_PREFIX}me`)) {
        void router.navigate(['/connexion']);
      }
      return throwError(() => error);
    }),
  );
};
