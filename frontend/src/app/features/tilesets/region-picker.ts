import { ChangeDetectionStrategy, Component, computed, input, model, signal } from '@angular/core';
import { NgTemplateOutlet } from '@angular/common';
import { UiBadge, UiButton, UiTextField } from 'ic-angular-uikit';
import { Region } from '../../core/api';

interface Node {
  readonly region: Region;
  readonly children: Node[];
}

/** Retire accents et casse pour la recherche (« Rhône » trouve « rhone »). */
function fold(text: string): string {
  return text.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase();
}

/**
 * Choix des régions Geofabrik : arbre continents → pays → régions (boutons de dépliage aria-expanded),
 * ou liste à plat filtrée dès qu'on cherche. Cases à cocher natives : plus de 500 régions à afficher.
 */
@Component({
  selector: 'app-region-picker',
  imports: [NgTemplateOutlet, UiTextField, UiBadge, UiButton],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <fieldset>
      <legend>Régions OpenStreetMap</legend>
      <div class="choisies" aria-live="polite">
        @for (id of selected(); track id) {
          <span class="puce">
            @if (coveredBy(id); as parent) {
              <ui-badge tone="neutral" [attr.title]="'Déjà incluse dans ' + parent + ' : ignorée à la génération'">{{ nameOf(id) }} (incluse dans {{ parent }})</ui-badge>
            } @else {
              <ui-badge tone="primary">{{ nameOf(id) }}</ui-badge>
            }
            <button uiButton type="button" variant="ghost" size="sm" [iconOnly]="true" icon="lucide:x" [attr.aria-label]="'Retirer ' + nameOf(id)" (click)="toggle(id)"></button>
          </span>
        } @empty {
          <span class="muted">Aucune région choisie.</span>
        }
      </div>
      <ui-text-field
        ariaLabel="Rechercher une région"
        type="search"
        placeholder="Rechercher : France, Bretagne, Bavière…"
        prefixIcon="lucide:search"
        [clearable]="true"
        [value]="query()"
        (valueChange)="query.set($event)"
      />
      <div class="arbre" tabindex="-1">
        @if (query().trim().length >= 2) {
          <ul>
            @for (r of matches(); track r.id) {
              <li>
                <label>
                  <input type="checkbox" [checked]="isSelected(r.id) || !!coveredBy(r.id)" [disabled]="!!coveredBy(r.id)" (change)="toggle(r.id)" />
                  {{ r.name }} <span class="muted">{{ path(r) }}</span>
                  @if (coveredBy(r.id); as parent) {
                    <span class="muted">— incluse dans {{ parent }}</span>
                  }
                </label>
              </li>
            } @empty {
              <li class="muted">Aucune région ne correspond.</li>
            }
          </ul>
        } @else {
          <ng-template #branch let-nodes>
            <ul>
              @for (node of nodes; track node.region.id) {
                <li>
                  <div class="ligne">
                    <label>
                      <input
                        type="checkbox"
                        [checked]="isSelected(node.region.id) || !!coveredBy(node.region.id)"
                        [disabled]="!!coveredBy(node.region.id)"
                        (change)="toggle(node.region.id)"
                      />
                      {{ node.region.name }}
                      @if (coveredBy(node.region.id); as parent) {
                        <span class="muted">— incluse</span>
                      }
                    </label>
                    @if (node.children.length > 0) {
                      <button
                        type="button"
                        class="deplier"
                        [attr.aria-expanded]="isOpen(node.region.id)"
                        [attr.aria-label]="(isOpen(node.region.id) ? 'Replier ' : 'Déplier ') + node.region.name"
                        (click)="toggleOpen(node.region.id)"
                      >
                        {{ isOpen(node.region.id) ? '▾' : '▸' }} {{ node.children.length }}
                      </button>
                    }
                  </div>
                  @if (node.children.length > 0 && isOpen(node.region.id)) {
                    <ng-container *ngTemplateOutlet="branch; context: { $implicit: node.children }" />
                  }
                </li>
              }
            </ul>
          </ng-template>
          <ng-container *ngTemplateOutlet="branch; context: { $implicit: tree() }" />
        }
      </div>
      <p class="muted aide">
        Plusieurs régions sont fusionnées avant la génération. Cocher une région inclut toutes ses sous-régions. Plus la zone est
        grande, plus il faut de mémoire : compter à peu près autant de mémoire libre que la taille de l’extrait (France : 5 Go,
        Europe : 33 Go).
      </p>
    </fieldset>
  `,
  styles: `
    fieldset {
      border: 1px solid var(--ui-color-border);
      border-radius: 0.5rem;
      padding: 1rem;
      display: grid;
      gap: 0.75rem;
      min-width: 0;
    }
    legend {
      padding: 0 0.25rem;
      font-weight: 600;
    }
    .choisies {
      display: flex;
      flex-wrap: wrap;
      gap: 0.25rem 0.5rem;
      align-items: center;
    }
    .puce {
      display: inline-flex;
      align-items: center;
    }
    .arbre {
      max-height: 22rem;
      overflow: auto;
      border: 1px solid var(--ui-color-border);
      border-radius: 0.375rem;
      padding: 0.5rem;
      background: var(--ui-color-surface);
    }
    ul {
      list-style: none;
      margin: 0;
      padding-left: 1.1rem;
    }
    .arbre > ul,
    .arbre > details > ul {
      padding-left: 0;
    }
    li {
      margin: 0.15rem 0;
    }
    .ligne {
      display: flex;
      align-items: center;
      gap: 0.5rem;
    }
    .deplier {
      border: 1px solid var(--ui-color-border);
      background: transparent;
      color: var(--ui-color-text-subtle);
      border-radius: 0.25rem;
      padding: 0 0.4rem;
      font: inherit;
      font-size: 0.8rem;
      cursor: pointer;
    }
    .deplier:focus-visible {
      outline: 2px solid var(--ui-color-focus-ring);
      outline-offset: 1px;
    }
    label {
      cursor: pointer;
    }
    label:has(input:disabled) {
      cursor: default;
    }
    input[type='checkbox'] {
      accent-color: var(--ui-color-primary);
      width: 1rem;
      height: 1rem;
      vertical-align: -0.15rem;
    }
    .aide {
      margin: 0;
      font-size: 0.85rem;
    }
  `,
})
export class RegionPicker {
  readonly regions = input.required<readonly Region[]>();
  readonly selected = model<readonly string[]>([]);
  protected readonly query = signal('');
  private readonly open = signal<ReadonlySet<string>>(new Set(['europe']));

  private readonly byId = computed(() => new Map(this.regions().map((r) => [r.id, r])));

  protected readonly tree = computed<Node[]>(() => {
    const children = new Map<string | null, Region[]>();
    for (const region of this.regions()) {
      const parent = region.parent && this.byId().has(region.parent) ? region.parent : null;
      children.set(parent, [...(children.get(parent) ?? []), region]);
    }
    const build = (parent: string | null): Node[] =>
      (children.get(parent) ?? []).sort((a, b) => a.name.localeCompare(b.name, 'fr')).map((region) => ({ region, children: build(region.id) }));
    return build(null);
  });

  protected readonly matches = computed(() => {
    const words = fold(this.query()).split(/\s+/).filter(Boolean);
    return this.regions()
      .filter((r) => {
        const text = fold(`${r.name} ${r.id} ${r.iso.join(' ')}`);
        return words.every((w) => text.includes(w));
      })
      .slice(0, 100);
  });

  protected isOpen(id: string): boolean {
    return this.open().has(id);
  }

  protected toggleOpen(id: string): void {
    this.open.update((set) => {
      const next = new Set(set);
      if (!next.delete(id)) {
        next.add(id);
      }
      return next;
    });
  }

  protected isSelected(id: string): boolean {
    return this.selected().includes(id);
  }

  /** Cocher une région retire ses sous-régions déjà cochées : elles y sont incluses. */
  protected toggle(id: string): void {
    this.selected.update((ids) => {
      if (ids.includes(id)) {
        return ids.filter((x) => x !== id);
      }
      return [...ids.filter((x) => !this.ancestors(x).includes(id)), id];
    });
  }

  /** Nom de la région cochée qui contient déjà celle-ci, ou null. */
  protected coveredBy(id: string): string | null {
    const selected = this.selected();
    const ancestor = this.ancestors(id).find((a) => selected.includes(a));
    return ancestor ? this.nameOf(ancestor) : null;
  }

  private ancestors(id: string): string[] {
    const ids: string[] = [];
    let parent = this.byId().get(id)?.parent;
    while (parent && ids.length < 10) {
      ids.push(parent);
      parent = this.byId().get(parent)?.parent;
    }
    return ids;
  }

  protected nameOf(id: string): string {
    return this.byId().get(id)?.name ?? id;
  }

  /** Parents d'une région, pour situer « Bretagne » dans « Europe › France ». */
  protected path(region: Region): string {
    const names: string[] = [];
    let parent = region.parent ? this.byId().get(region.parent) : undefined;
    while (parent) {
      names.unshift(parent.name);
      parent = parent.parent ? this.byId().get(parent.parent) : undefined;
    }
    return names.length ? `(${names.join(' › ')})` : '';
  }
}
