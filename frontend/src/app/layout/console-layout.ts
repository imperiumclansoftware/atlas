import { ChangeDetectionStrategy, Component, inject } from '@angular/core';
import { Router, RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import {
  ThemeService,
  UiButton,
  UiLayout,
  UiLayoutHeader,
  UiMenu,
  UiMenuItem,
  UiSidebar,
  UiSidebarFooter,
  UiSidebarToggle,
} from 'ic-angular-uikit';
import { AuthService } from '../core/auth.service';

interface NavLink {
  readonly path: string;
  readonly label: string;
  readonly icon: string;
  readonly exact: boolean;
}

/** Console : ui-layout de l'UiKit, navigation repliable en rail (icônes seules), tiroir sur mobile. */
@Component({
  selector: 'app-console-layout',
  imports: [RouterOutlet, RouterLink, RouterLinkActive, UiLayout, UiLayoutHeader, UiSidebar, UiSidebarFooter, UiSidebarToggle, UiMenu, UiMenuItem, UiButton],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <ui-layout contentLabel="Console Atlas">
      <header uiLayoutHeader class="entete">
        <button uiButton variant="ghost" [iconOnly]="true" icon="lucide:menu" aria-label="Afficher ou réduire la navigation" [uiSidebarToggle]="nav"></button>
        <a routerLink="/" class="marque">
          <img src="favicon.svg" alt="" width="28" height="28" />
          <span class="nom">Atlas</span>
          <span class="libelle muted">Serveur de cartes OpenStreetMap</span>
        </a>
        <span class="espace"></span>
        <button
          uiButton
          variant="ghost"
          [iconOnly]="true"
          [icon]="theme.isDark() ? 'lucide:sun' : 'lucide:moon'"
          [attr.aria-label]="theme.isDark() ? 'Passer au thème clair' : 'Passer au thème sombre'"
          (click)="theme.toggle()"
        ></button>
        <span class="utilisateur muted">{{ auth.currentUser()?.email }}</span>
      </header>

      <ui-sidebar #nav ariaLabel="Navigation de la console" collapseTo="rail" mode="push">
        <ui-menu ariaLabel="Console">
          @for (link of links; track link.path) {
            <a
              uiMenuItem
              [icon]="link.icon"
              [routerLink]="link.path"
              routerLinkActive="is-active"
              [routerLinkActiveOptions]="{ exact: link.exact }"
              ariaCurrentWhenActive="page"
              >{{ link.label }}</a
            >
          }
          <a uiMenuItem icon="lucide:book-open" href="documentation/" target="_blank" rel="noopener">Documentation</a>
        </ui-menu>
        <div uiSidebarFooter>
          <ui-menu ariaLabel="Session" [landmark]="false">
            <button uiMenuItem icon="lucide:log-out" (click)="logout()">Se déconnecter</button>
          </ui-menu>
        </div>
      </ui-sidebar>

      <router-outlet />
    </ui-layout>
  `,
  styles: `
    .entete {
      display: flex;
      align-items: center;
      gap: 0.75rem;
      padding: 0.5rem 1rem;
      border-bottom: 1px solid var(--ui-color-border);
      background: var(--ui-color-surface);
    }
    .marque {
      display: flex;
      align-items: center;
      gap: 0.6rem;
      color: inherit;
      text-decoration: none;
    }
    .nom {
      font-weight: 700;
      font-size: 1.15rem;
    }
    .espace {
      flex: 1;
    }
    @media (max-width: 48rem) {
      .libelle,
      .utilisateur {
        display: none;
      }
    }
  `,
})
export class ConsoleLayout {
  protected readonly auth = inject(AuthService);
  protected readonly theme = inject(ThemeService);
  private readonly router = inject(Router);

  protected readonly links: readonly NavLink[] = [
    { path: '/', label: 'Tableau de bord', icon: 'lucide:layout-dashboard', exact: true },
    { path: '/jeux', label: 'Jeux de tuiles', icon: 'lucide:layers', exact: false },
    { path: '/visionneuse', label: 'Visionneuse', icon: 'lucide:map', exact: false },
    { path: '/generations', label: 'Générations', icon: 'lucide:refresh-cw', exact: false },
    { path: '/cles', label: 'Clés d’accès', icon: 'lucide:key-round', exact: false },
    { path: '/reglages', label: 'Réglages', icon: 'lucide:settings', exact: false },
    { path: '/comptes', label: 'Comptes', icon: 'lucide:users', exact: false },
  ];

  protected logout(): void {
    this.auth.logout().subscribe({ complete: () => void this.router.navigate(['/connexion']) });
  }
}
