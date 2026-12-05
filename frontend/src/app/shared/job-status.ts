import { ChangeDetectionStrategy, Component, computed, input } from '@angular/core';
import { UiBadge, UiProgress } from 'ic-angular-uikit';
import { Job } from '../core/api';
import { JOB_STAGE, JOB_STATUS } from '../core/format';

/** Statut d'une génération : pastille (texte + icône, jamais la couleur seule) et barre d'avancement si active. */
@Component({
  selector: 'app-job-status',
  imports: [UiBadge, UiProgress],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <ui-badge [tone]="status().tone" [icon]="status().icon">{{ status().label }}</ui-badge>
    @if (job().status === 'running') {
      <ui-progress
        class="barre"
        [value]="job().progress"
        size="sm"
        [label]="stage()"
        [animated]="true"
        [striped]="true"
      />
    }
  `,
  styles: `
    :host {
      display: grid;
      gap: 0.35rem;
      justify-items: start;
      min-width: 10rem;
    }
    .barre {
      width: 100%;
    }
  `,
})
export class JobStatusView {
  readonly job = input.required<Job>();
  protected readonly status = computed(() => JOB_STATUS[this.job().status]);
  protected readonly stage = computed(() => {
    const job = this.job();
    return job.message ?? JOB_STAGE[job.stage ?? ''] ?? 'Génération';
  });
}
