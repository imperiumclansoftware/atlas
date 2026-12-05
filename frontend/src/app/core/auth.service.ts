import { HttpClient } from '@angular/common/http';
import { Injectable, computed, inject, signal } from '@angular/core';
import { Observable, catchError, map, of, tap } from 'rxjs';

export interface CurrentUser {
  readonly id: string; // UUID opaque : ni généré ni interprété côté client
  readonly email: string;
  readonly roles: readonly string[];
}

/**
 * État d'authentification en mémoire uniquement (signal).
 * Jamais de jeton ni de donnée personnelle dans localStorage / sessionStorage.
 */
@Injectable({ providedIn: 'root' })
export class AuthService {
  private readonly http = inject(HttpClient);
  private readonly user = signal<CurrentUser | null>(null);

  readonly currentUser = this.user.asReadonly();
  readonly isAuthenticated = computed(() => this.user() !== null);
  readonly isAdmin = computed(() => this.user()?.roles.includes('ROLE_ADMIN') ?? false);

  /** Recharge la session existante (cookie HttpOnly) au démarrage ou après un rafraîchissement. */
  refresh(): Observable<CurrentUser | null> {
    return this.http.get<CurrentUser>('api/me').pipe(
      catchError(() => of(null)),
      tap((user) => this.user.set(user)),
    );
  }

  login(email: string, password: string): Observable<CurrentUser> {
    return this.http.post<CurrentUser>('api/login', { email, password }).pipe(tap((user) => this.user.set(user)));
  }

  logout(): Observable<void> {
    return this.http.post<null>('api/logout', null).pipe(
      map(() => undefined),
      tap(() => this.user.set(null)),
    );
  }
}
