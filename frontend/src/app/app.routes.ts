import { Routes } from '@angular/router';
import { authGuard } from './core/auth.guard';

export const routes: Routes = [
  { path: 'connexion', title: 'Connexion — Atlas', loadComponent: () => import('./features/login/login').then((m) => m.Login) },
  { path: 'installation', title: 'Installation — Atlas', loadComponent: () => import('./features/setup/setup').then((m) => m.Setup) },
  {
    path: '',
    canActivate: [authGuard],
    loadComponent: () => import('./layout/console-layout').then((m) => m.ConsoleLayout),
    children: [
      { path: '', pathMatch: 'full', title: 'Tableau de bord — Atlas', loadComponent: () => import('./features/dashboard/dashboard').then((m) => m.DashboardPage) },
      { path: 'jeux', title: 'Jeux de tuiles — Atlas', loadComponent: () => import('./features/tilesets/tilesets').then((m) => m.TilesetsPage) },
      { path: 'jeux/nouveau', title: 'Nouveau jeu — Atlas', loadComponent: () => import('./features/tilesets/tileset-form').then((m) => m.TilesetForm) },
      { path: 'jeux/:id', title: 'Jeu de tuiles — Atlas', loadComponent: () => import('./features/tilesets/tileset-detail').then((m) => m.TilesetDetail) },
      { path: 'jeux/:id/modifier', title: 'Modifier le jeu — Atlas', loadComponent: () => import('./features/tilesets/tileset-form').then((m) => m.TilesetForm) },
      { path: 'visionneuse', title: 'Visionneuse — Atlas', loadComponent: () => import('./features/viewer/viewer').then((m) => m.ViewerPage) },
      { path: 'generations', title: 'Générations — Atlas', loadComponent: () => import('./features/jobs/jobs').then((m) => m.JobsPage) },
      { path: 'cles', title: 'Clés d’accès — Atlas', loadComponent: () => import('./features/keys/keys').then((m) => m.KeysPage) },
      { path: 'reglages', title: 'Réglages — Atlas', loadComponent: () => import('./features/settings/settings').then((m) => m.SettingsPage) },
      { path: 'comptes', title: 'Comptes — Atlas', loadComponent: () => import('./features/users/users').then((m) => m.UsersPage) },
    ],
  },
  { path: '**', redirectTo: '' },
];
