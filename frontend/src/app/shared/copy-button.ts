import { ChangeDetectionStrategy, Component, input, signal } from '@angular/core';
import { UiButton } from 'ic-angular-uikit';

/** Bouton « Copier » (presse-papiers), avec confirmation brève annoncée aux lecteurs d'écran. */
@Component({
  selector: 'app-copy-button',
  imports: [UiButton],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <button uiButton type="button" variant="ghost" size="sm" [icon]="copied() ? 'lucide:check' : 'lucide:copy'" (click)="copy()">
      {{ copied() ? 'Copié' : label() }}
    </button>
    <span class="visually-hidden" aria-live="polite">{{ copied() ? 'Copié dans le presse-papiers' : '' }}</span>
  `,
})
export class CopyButton {
  readonly text = input.required<string>();
  readonly label = input('Copier');
  protected readonly copied = signal(false);

  protected copy(): void {
    void navigator.clipboard.writeText(this.text()).then(() => {
      this.copied.set(true);
      setTimeout(() => this.copied.set(false), 2000);
    });
  }
}
