import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, map } from 'rxjs';

export type Access = 'public' | 'key';
export type Schedule = 'none' | 'daily' | 'weekly' | 'monthly';
export type JobStatus = 'queued' | 'running' | 'succeeded' | 'failed' | 'cancelled';

export interface Job {
  readonly id: string;
  readonly status: JobStatus;
  readonly stage: string | null;
  readonly progress: number;
  readonly message: string | null;
  readonly trigger: 'manual' | 'schedule';
  readonly cancelRequested: boolean;
  readonly queuedAt: string;
  readonly startedAt: string | null;
  readonly finishedAt: string | null;
  readonly tileset?: { readonly id: string; readonly slug: string; readonly name: string };
}

export interface Tileset {
  readonly id: string;
  readonly slug: string;
  readonly name: string;
  readonly description: string;
  readonly regions: readonly string[];
  readonly maxZoom: number;
  readonly language: string;
  readonly access: Access;
  readonly schedule: Schedule;
  readonly nextRunAt: string | null;
  readonly createdAt: string;
  readonly published: boolean;
  readonly version: number;
  readonly builtAt: string | null;
  readonly dataDate: string | null;
  readonly fileSize: number | null;
  readonly tileCount: number | null;
  readonly bounds: readonly number[] | null;
  readonly center: readonly number[] | null;
  readonly activeJob: Job | null;
  readonly lastJob: Job | null;
  readonly urls: { readonly base: string; readonly tilejson: string; readonly tiles: string; readonly style: string };
}

export interface TilesetInput {
  readonly name: string;
  readonly slug?: string;
  readonly description: string;
  readonly regions: readonly string[];
  readonly maxZoom: number;
  readonly language: string;
  readonly access: Access;
  readonly schedule: Schedule;
}

export interface Region {
  readonly id: string;
  readonly name: string;
  readonly parent: string | null;
  readonly iso: readonly string[];
}

export interface MapStyle {
  readonly id: string;
  readonly name: string;
  readonly source: string | null;
  readonly license: string | null;
}

export interface ApiKey {
  readonly id: string;
  readonly name: string;
  readonly hint: string;
  readonly tilesets: readonly string[] | null;
  readonly origins: readonly string[];
  readonly createdAt: string;
  readonly revokedAt: string | null;
  /** Présente uniquement dans la réponse de création. */
  readonly secret?: string;
}

export interface ApiKeyInput {
  readonly name: string;
  readonly tilesets: readonly string[] | null;
  readonly origins: readonly string[];
}

export interface Settings {
  readonly publicUrl: string;
  readonly attribution: string;
  readonly corsOrigins: readonly string[];
  readonly cacheMaxAge: number;
  readonly geofabrikUrl: string;
  readonly javaMemory: string;
  readonly buildThreads: number;
  readonly keepSources: boolean;
}

export interface Dashboard {
  readonly tilesets: { readonly total: number; readonly published: number; readonly bytes: number };
  readonly jobs: { readonly queued: number; readonly running: number; readonly failed: number };
  readonly keys: number;
  readonly disk: { readonly free: number | null; readonly total: number | null };
  readonly sourcesBytes: number;
  readonly worker: { readonly lastSeen: string | null; readonly alive: boolean };
  readonly tools: { readonly java: string | null; readonly planetiler: string | null; readonly osmium: string | null };
}

export interface AdminUser {
  readonly id: string;
  readonly email: string;
  readonly createdAt: string;
}

interface Items<T> {
  readonly items: T[];
}

/** Toutes les routes d'administration. Les identifiants sont toujours encodés dans les URL. */
@Injectable({ providedIn: 'root' })
export class AtlasApi {
  private readonly http = inject(HttpClient);

  dashboard(): Observable<Dashboard> {
    return this.http.get<Dashboard>('api/admin/dashboard');
  }

  tilesets(): Observable<Tileset[]> {
    return this.http.get<Items<Tileset>>('api/admin/tilesets').pipe(map((r) => r.items));
  }

  tileset(id: string): Observable<Tileset> {
    return this.http.get<Tileset>(`api/admin/tilesets/${encodeURIComponent(id)}`);
  }

  createTileset(input: TilesetInput): Observable<Tileset> {
    return this.http.post<Tileset>('api/admin/tilesets', input);
  }

  updateTileset(id: string, input: TilesetInput): Observable<Tileset> {
    return this.http.put<Tileset>(`api/admin/tilesets/${encodeURIComponent(id)}`, input);
  }

  deleteTileset(id: string): Observable<void> {
    return this.http.delete<null>(`api/admin/tilesets/${encodeURIComponent(id)}`).pipe(map(() => undefined));
  }

  build(id: string): Observable<Job> {
    return this.http.post<Job>(`api/admin/tilesets/${encodeURIComponent(id)}/build`, {});
  }

  previewToken(id: string): Observable<{ token: string; expiresAt: string }> {
    return this.http.post<{ token: string; expiresAt: string }>(`api/admin/tilesets/${encodeURIComponent(id)}/preview-token`, {});
  }

  jobs(tilesetId?: string, limit = 50): Observable<Job[]> {
    let params = new HttpParams().set('limit', limit);
    if (tilesetId) {
      params = params.set('tileset', tilesetId);
    }
    return this.http.get<Items<Job>>('api/admin/jobs', { params }).pipe(map((r) => r.items));
  }

  jobLog(id: string): Observable<string> {
    return this.http.get<{ log: string }>(`api/admin/jobs/${encodeURIComponent(id)}/log`).pipe(map((r) => r.log));
  }

  cancelJob(id: string): Observable<Job> {
    return this.http.post<Job>(`api/admin/jobs/${encodeURIComponent(id)}/cancel`, {});
  }

  regions(refresh = false): Observable<{ items: Region[]; cachedAt: string | null }> {
    const params = refresh ? new HttpParams().set('refresh', 1) : undefined;
    return this.http.get<{ items: Region[]; cachedAt: string | null }>('api/admin/regions', { params });
  }

  styles(): Observable<MapStyle[]> {
    return this.http.get<Items<MapStyle>>('api/admin/styles').pipe(map((r) => r.items));
  }

  keys(): Observable<ApiKey[]> {
    return this.http.get<Items<ApiKey>>('api/admin/keys').pipe(map((r) => r.items));
  }

  createKey(input: ApiKeyInput): Observable<ApiKey> {
    return this.http.post<ApiKey>('api/admin/keys', input);
  }

  updateKey(id: string, input: ApiKeyInput): Observable<ApiKey> {
    return this.http.put<ApiKey>(`api/admin/keys/${encodeURIComponent(id)}`, input);
  }

  revokeKey(id: string): Observable<ApiKey> {
    return this.http.post<ApiKey>(`api/admin/keys/${encodeURIComponent(id)}/revoke`, {});
  }

  deleteKey(id: string): Observable<void> {
    return this.http.delete<null>(`api/admin/keys/${encodeURIComponent(id)}`).pipe(map(() => undefined));
  }

  settings(): Observable<Settings> {
    return this.http.get<Settings>('api/admin/settings');
  }

  saveSettings(input: Settings): Observable<Settings> {
    return this.http.put<Settings>('api/admin/settings', input);
  }

  users(): Observable<AdminUser[]> {
    return this.http.get<Items<AdminUser>>('api/admin/users').pipe(map((r) => r.items));
  }

  createUser(email: string, password: string): Observable<AdminUser> {
    return this.http.post<AdminUser>('api/admin/users', { email, password });
  }

  deleteUser(id: string): Observable<void> {
    return this.http.delete<null>(`api/admin/users/${encodeURIComponent(id)}`).pipe(map(() => undefined));
  }

  changePassword(current: string, password: string): Observable<void> {
    return this.http.put<null>('api/admin/users/me/password', { current, password }).pipe(map(() => undefined));
  }

  setupRequired(): Observable<boolean> {
    return this.http.get<{ required: boolean }>('api/setup').pipe(map((r) => r.required));
  }

  setup(token: string, email: string, password: string): Observable<void> {
    // Adresse de la console vue par le navigateur (sous-chemin compris) : valeur initiale de l'adresse publique.
    const publicUrl = new URL('.', document.baseURI).href.replace(/\/$/, '');
    return this.http.post<unknown>('api/setup', { token, email, password, publicUrl }).pipe(map(() => undefined));
  }
}
