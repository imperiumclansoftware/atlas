import { ChangeDetectionStrategy, Component, DestroyRef, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { UiAlert, UiButton, UiCell, UiTable, UiTableColumn } from 'ic-angular-uikit';
import { AtlasApi, Job } from '../../core/api';
import { apiError, formatDate, formatDuration, JOB_STATUS } from '../../core/format';
import { JobStatusView } from '../../shared/job-status';
import { JobLogDialog } from './job-log-dialog';

@Component({
  selector: 'app-jobs',
  imports: [RouterLink, UiTable, UiCell, UiButton, UiAlert, JobStatusView, JobLogDialog],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="page">
      <div class="page-head">
        <h1>Générations</h1>
      </div>
      <p class="muted intro">
        Une génération à la fois : téléchargement des extraits Geofabrik, fusion, génération par Planetiler, puis
        remplacement atomique de l’archive servie. Les mises à jour planifiées ne régénèrent que si les données ont changé.
      </p>
      @if (error()) {
        <ui-alert tone="danger" [autoHide]="false" [dismissible]="true" (dismissed)="error.set('')">{{ error() }}</ui-alert>
      }
      <ui-table [data]="jobs()" [columns]="columns" [trackBy]="trackById" caption="Générations récentes" emptyText="Aucune génération." [paginated]="true" [pageSize]="20">
        <ng-template uiCell="tileset" let-row>
          <a [routerLink]="['/jeux', row.tileset?.id]">{{ row.tileset?.name }}</a>
        </ng-template>
        <ng-template uiCell="status" let-row>
          <app-job-status [job]="row" />
        </ng-template>
        <ng-template uiCell="actions" let-row>
          <div class="actions">
            <button uiButton variant="ghost" size="sm" icon="lucide:file-text" (click)="logJob.set(row)">Journal</button>
            @if ((row.status === 'running' || row.status === 'queued') && !row.cancelRequested) {
              <button uiButton variant="outline" size="sm" icon="lucide:ban" (click)="cancel(row)">Annuler</button>
            }
          </div>
        </ng-template>
      </ui-table>
      <app-job-log-dialog [job]="logJob()" (closed)="logJob.set(null)" />
    </div>
  `,
  styles: `
    .intro {
      margin: 0;
      max-width: 60rem;
    }
  `,
})
export class JobsPage {
  private readonly api = inject(AtlasApi);
  protected readonly jobs = signal<Job[]>([]);
  protected readonly logJob = signal<Job | null>(null);
  protected readonly error = signal('');
  protected readonly trackById = (row: Job) => row.id;

  protected readonly columns: UiTableColumn<Job>[] = [
    { key: 'tileset', header: 'Jeu de tuiles', value: (j) => j.tileset?.name ?? '' },
    { key: 'status', header: 'Statut', value: (j) => JOB_STATUS[j.status].label },
    { key: 'trigger', header: 'Origine', value: (j) => (j.trigger === 'schedule' ? 'Planifiée' : 'Manuelle') },
    { key: 'queuedAt', header: 'Demandée le', value: (j) => formatDate(j.queuedAt) },
    { key: 'duration', header: 'Durée', value: (j) => formatDuration(j.startedAt, j.finishedAt) },
    { key: 'message', header: 'Message', value: (j) => (j.status === 'running' ? '' : (j.message ?? '')) },
    { key: 'actions', header: 'Actions', exportable: false, searchable: false },
  ];

  constructor() {
    this.load();
    const timer = setInterval(() => this.load(), 3000);
    inject(DestroyRef).onDestroy(() => clearInterval(timer));
  }

  protected cancel(job: Job): void {
    this.api.cancelJob(job.id).subscribe({ next: () => this.load(), error: (e: unknown) => this.error.set(apiError(e)) });
  }

  private load(): void {
    this.api.jobs(undefined, 200).subscribe((jobs) => this.jobs.set(jobs));
  }
}
