import { ChangeDetectionStrategy, Component, DestroyRef, ElementRef, effect, inject, input, output, signal, viewChild } from '@angular/core';
import { UiButton, UiDialog, UiDialogFooter } from 'ic-angular-uikit';
import { AtlasApi, Job } from '../../core/api';

/** Journal d'une génération (texte brut, rafraîchi toutes les 3 s tant qu'elle est active). */
@Component({
  selector: 'app-job-log-dialog',
  imports: [UiDialog, UiDialogFooter, UiButton],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <ui-dialog [open]="!!job()" (closed)="closed.emit()" [title]="'Journal — ' + (job()?.tileset?.name ?? 'génération')" size="lg">
      <pre #pre class="code-block journal" tabindex="0" aria-label="Journal de la génération">{{ log() || 'Journal vide pour l’instant.' }}</pre>
      <div uiDialogFooter>
        <button uiButton variant="ghost" icon="lucide:refresh-cw" (click)="load()">Actualiser</button>
        <button uiButton (click)="closed.emit()">Fermer</button>
      </div>
    </ui-dialog>
  `,
  styles: `
    .journal {
      max-height: 60vh;
      min-height: 12rem;
      overflow: auto;
      white-space: pre-wrap;
      overflow-wrap: anywhere;
    }
  `,
})
export class JobLogDialog {
  readonly job = input<Job | null>(null);
  readonly closed = output();

  private readonly api = inject(AtlasApi);
  private readonly pre = viewChild<ElementRef<HTMLElement>>('pre');
  protected readonly log = signal('');

  constructor() {
    effect(() => {
      if (this.job()) {
        this.log.set('');
        this.load();
      }
    });
    const timer = setInterval(() => {
      const job = this.job();
      if (job && (job.status === 'running' || job.status === 'queued')) {
        this.load();
      }
    }, 3000);
    inject(DestroyRef).onDestroy(() => clearInterval(timer));
  }

  protected load(): void {
    const job = this.job();
    if (!job) {
      return;
    }
    this.api.jobLog(job.id).subscribe((text) => {
      const el = this.pre()?.nativeElement;
      const atBottom = !el || el.scrollHeight - el.scrollTop - el.clientHeight < 40;
      this.log.set(text);
      if (atBottom && el) {
        // Suit la fin du journal, sauf si l'utilisateur est remonté pour lire.
        setTimeout(() => (el.scrollTop = el.scrollHeight));
      }
    });
  }
}
