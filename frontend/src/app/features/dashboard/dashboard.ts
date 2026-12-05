import { ChangeDetectionStrategy, Component, DestroyRef, computed, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { UiAlert, UiBadge, UiButton, UiCard, UiCardHeader, UiProgress, UiProgressThreshold } from 'ic-angular-uikit';
import { AtlasApi, Dashboard, Job } from '../../core/api';
import { formatBytes, formatDate, formatDuration } from '../../core/format';
import { JobStatusView } from '../../shared/job-status';

@Component({
  selector: 'app-dashboard',
  imports: [RouterLink, UiCard, UiCardHeader, UiBadge, UiButton, UiProgress, UiAlert, JobStatusView],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="page">
      <div class="page-head">
        <h1>Tableau de bord</h1>
        <a uiButton routerLink="/jeux/nouveau" icon="lucide:plus">Nouveau jeu de tuiles</a>
      </div>

      @if (data(); as d) {
        @if (!d.worker.alive) {
          <ui-alert tone="warning" title="Processus de génération silencieux" [autoHide]="false">
            Le processus de fond ne s’est pas manifesté depuis
            {{ d.worker.lastSeen ? formatDate(d.worker.lastSeen) : 'le démarrage' }} : les générations restent en attente.
            Vérifier les journaux du conteneur.
          </ui-alert>
        }

        <div class="grid-cards">
          <ui-card appearance="outlined">
            <p class="chiffre">{{ d.tilesets.published }}<span class="muted"> / {{ d.tilesets.total }}</span></p>
            <p class="muted">jeux de tuiles publiés</p>
            <p>{{ formatBytes(d.tilesets.bytes) }} de tuiles</p>
          </ui-card>
          <ui-card appearance="outlined">
            <p class="chiffre">{{ d.jobs.running + d.jobs.queued }}</p>
            <p class="muted">génération(s) en cours ou en attente</p>
            @if (d.jobs.failed > 0) {
              <ui-badge tone="danger" icon="lucide:circle-x">{{ d.jobs.failed }} en échec</ui-badge>
            }
          </ui-card>
          <ui-card appearance="outlined">
            <p class="chiffre">{{ d.keys }}</p>
            <p class="muted">clé(s) d’accès active(s)</p>
            <a routerLink="/cles">Gérer les clés</a>
          </ui-card>
          <ui-card appearance="outlined">
            <p class="muted">Espace disque (volume de données)</p>
            @if (diskUsed() !== null) {
              <ui-progress
                [value]="diskUsed()"
                label="Occupation du disque"
                [hideLabel]="true"
                [thresholds]="diskThresholds"
              />
              <p>{{ formatBytes(d.disk.free) }} libres sur {{ formatBytes(d.disk.total) }}</p>
            }
            <p class="muted">Extraits et sources : {{ formatBytes(d.sourcesBytes) }}</p>
          </ui-card>
        </div>

        <div class="deux">
          <ui-card appearance="outlined">
            <h2 uiCardHeader>Dernières générations</h2>
            @if (jobs().length === 0) {
              <p class="muted">Aucune génération pour l’instant.</p>
            }
            <ul class="liste">
              @for (job of jobs(); track job.id) {
                <li>
                  <div>
                    <a [routerLink]="['/jeux', job.tileset?.id]">{{ job.tileset?.name }}</a>
                    <div class="muted petit">{{ formatDate(job.queuedAt) }} · {{ formatDuration(job.startedAt, job.finishedAt) }}</div>
                  </div>
                  <app-job-status [job]="job" />
                </li>
              }
            </ul>
            <a routerLink="/generations">Toutes les générations</a>
          </ui-card>

          <ui-card appearance="outlined">
            <h2 uiCardHeader>Serveur</h2>
            <dl class="facts">
              <dt>Processus de fond</dt>
              <dd>
                <ui-badge [tone]="d.worker.alive ? 'success' : 'warning'" [icon]="d.worker.alive ? 'lucide:circle-check' : 'lucide:clock'">
                  {{ d.worker.alive ? 'Actif' : 'Silencieux' }}
                </ui-badge>
              </dd>
              <dt>Planetiler</dt>
              <dd>{{ d.tools.planetiler ?? 'introuvable' }}</dd>
              <dt>Java</dt>
              <dd>{{ d.tools.java ?? 'introuvable' }}</dd>
              <dt>osmium</dt>
              <dd>{{ d.tools.osmium ?? 'introuvable' }}</dd>
            </dl>
          </ui-card>
        </div>
      } @else if (error()) {
        <ui-alert tone="danger" [autoHide]="false">{{ error() }}</ui-alert>
      }
    </div>
  `,
  styles: `
    .chiffre {
      font-size: 2rem;
      font-weight: 700;
      margin: 0;
    }
    p {
      margin: 0.25rem 0;
    }
    h2 {
      font-size: 1.1rem;
      margin: 0;
    }
    .deux {
      display: grid;
      gap: 1rem;
      grid-template-columns: repeat(auto-fit, minmax(22rem, 1fr));
    }
    .liste {
      list-style: none;
      padding: 0;
      margin: 0 0 0.75rem;
      display: grid;
      gap: 0.75rem;
      li {
        display: flex;
        justify-content: space-between;
        gap: 1rem;
        align-items: start;
      }
    }
    .petit {
      font-size: 0.85rem;
    }
  `,
})
export class DashboardPage {
  private readonly api = inject(AtlasApi);
  protected readonly data = signal<Dashboard | null>(null);
  protected readonly jobs = signal<Job[]>([]);
  protected readonly error = signal('');
  protected readonly diskThresholds: UiProgressThreshold[] = [
    { value: 80, tone: 'warning' },
    { value: 92, tone: 'danger' },
  ];
  protected readonly formatBytes = formatBytes;
  protected readonly formatDate = formatDate;
  protected readonly formatDuration = formatDuration;

  protected readonly diskUsed = computed(() => {
    const disk = this.data()?.disk;
    return disk?.free != null && disk.total ? Math.round(((disk.total - disk.free) / disk.total) * 100) : null;
  });

  constructor() {
    this.load();
    const timer = setInterval(() => this.load(), 5000);
    inject(DestroyRef).onDestroy(() => clearInterval(timer));
  }

  private load(): void {
    this.api.dashboard().subscribe({ next: (d) => this.data.set(d), error: () => this.error.set('Tableau de bord indisponible.') });
    this.api.jobs(undefined, 6).subscribe((jobs) => this.jobs.set(jobs));
  }
}
