import { HttpErrorResponse } from '@angular/common/http';
import { JobStatus, Schedule } from './api';
import { UiTone } from 'ic-angular-uikit';

const sizeUnits = ['o', 'Ko', 'Mo', 'Go', 'To'];

/** Taille lisible : 1 536 → « 1,5 Ko ». */
export function formatBytes(bytes: number | null | undefined): string {
  if (bytes === null || bytes === undefined) {
    return '—';
  }
  let value = bytes;
  let unit = 0;
  while (value >= 1024 && unit < sizeUnits.length - 1) {
    value /= 1024;
    unit++;
  }
  return unit === 0 ? `${bytes} o` : `${value.toLocaleString('fr-FR', { maximumFractionDigits: 1 })} ${sizeUnits[unit]}`;
}

const dateFormat = new Intl.DateTimeFormat('fr-FR', { dateStyle: 'medium', timeStyle: 'short' });
const dayFormat = new Intl.DateTimeFormat('fr-FR', { dateStyle: 'long' });

export function formatDate(value: string | null | undefined): string {
  return value ? dateFormat.format(new Date(value)) : '—';
}

export function formatDay(value: string | null | undefined): string {
  return value ? dayFormat.format(new Date(value)) : '—';
}

/** Durée entre deux dates : « 3 min 12 s ». */
export function formatDuration(from: string | null, to: string | null): string {
  if (!from) {
    return '—';
  }
  const seconds = Math.max(0, Math.round(((to ? new Date(to) : new Date()).getTime() - new Date(from).getTime()) / 1000));
  const h = Math.floor(seconds / 3600);
  const m = Math.floor((seconds % 3600) / 60);
  const s = seconds % 60;
  return h > 0 ? `${h} h ${m} min` : m > 0 ? `${m} min ${s} s` : `${s} s`;
}

export const JOB_STATUS: Record<JobStatus, { label: string; tone: UiTone; icon: string }> = {
  queued: { label: 'En attente', tone: 'neutral', icon: 'lucide:clock' },
  running: { label: 'En cours', tone: 'primary', icon: 'lucide:loader' },
  succeeded: { label: 'Réussie', tone: 'success', icon: 'lucide:circle-check' },
  failed: { label: 'Échec', tone: 'danger', icon: 'lucide:circle-x' },
  cancelled: { label: 'Annulée', tone: 'warning', icon: 'lucide:ban' },
};

export const JOB_STAGE: Record<string, string> = {
  download: 'Téléchargement',
  merge: 'Fusion',
  generate: 'Génération',
  publish: 'Publication',
};

export const SCHEDULES: { value: Schedule; label: string }[] = [
  { value: 'none', label: 'Jamais (manuelle)' },
  { value: 'daily', label: 'Chaque jour' },
  { value: 'weekly', label: 'Chaque semaine' },
  { value: 'monthly', label: 'Chaque mois' },
];

export const LANGUAGES: { value: string; label: string }[] = [
  { value: 'fr', label: 'Français' },
  { value: 'en', label: 'Anglais' },
  { value: 'de', label: 'Allemand' },
  { value: 'es', label: 'Espagnol' },
  { value: 'it', label: 'Italien' },
  { value: 'nl', label: 'Néerlandais' },
  { value: 'pt', label: 'Portugais' },
  { value: 'br', label: 'Breton' },
  { value: 'oc', label: 'Occitan' },
  { value: '', label: 'Nom local (sans traduction)' },
];

/** Message lisible d'une erreur d'API (detail Symfony, violations de validation, ou repli générique). */
export function apiError(error: unknown, fallback = 'L’opération a échoué.'): string {
  if (!(error instanceof HttpErrorResponse)) {
    return fallback;
  }
  const body: unknown = error.error;
  if (body && typeof body === 'object') {
    const violations = (body as { violations?: { title?: string }[] }).violations;
    if (Array.isArray(violations) && violations.length > 0) {
      return violations.map((v) => v.title ?? '').filter(Boolean).join(' ');
    }
    const detail = (body as { detail?: unknown }).detail;
    if (typeof detail === 'string' && detail !== '') {
      return detail;
    }
  }
  if (error.status === 0) {
    return 'Serveur injoignable.';
  }
  return fallback;
}
