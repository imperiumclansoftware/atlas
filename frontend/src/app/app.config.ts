import { ApplicationConfig, LOCALE_ID, provideAppInitializer, provideBrowserGlobalErrorListeners } from '@angular/core';
import { registerLocaleData } from '@angular/common';
import localeFr from '@angular/common/locales/fr';
import { provideHttpClient, withFetch, withInterceptors, withXsrfConfiguration } from '@angular/common/http';
import { provideRouter, withComponentInputBinding } from '@angular/router';
import { provideUiKit, provideUiValidation } from 'ic-angular-uikit';
import { routes } from './app.routes';
import { apiInterceptor } from './core/api.interceptor';
import { provideAtlasIcons } from './core/icons';
import { installMaplibreWorkerPolicy } from './core/trusted-types';

registerLocaleData(localeFr);

export const appConfig: ApplicationConfig = {
  providers: [
    provideBrowserGlobalErrorListeners(),
    { provide: LOCALE_ID, useValue: 'fr' },
    // Thème clair / sombre (suit le système par défaut) ; la préférence d'affichage est mémorisée localement.
    provideUiKit({ defaultTheme: 'system', themes: ['light', 'dark'] }),
    provideAtlasIcons(),
    provideUiValidation({ showErrorsWhen: 'touched' }),
    provideRouter(routes, withComponentInputBinding()),
    provideHttpClient(
      withFetch(),
      // CSRF « double submit » : HttpClient recopie le cookie XSRF-TOKEN posé par Symfony
      // dans l'en-tête X-XSRF-TOKEN sur les requêtes POST/PUT/PATCH/DELETE same-origin.
      withXsrfConfiguration({ cookieName: 'XSRF-TOKEN', headerName: 'X-XSRF-TOKEN' }),
      withInterceptors([apiInterceptor]),
    ),
    provideAppInitializer(() => installMaplibreWorkerPolicy()),
  ],
};
