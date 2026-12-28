import { registerLocaleData } from '@angular/common';
import { provideHttpClient, withFetch, withInterceptors, withXsrfConfiguration } from '@angular/common/http';
import localeFr from '@angular/common/locales/fr';
import { ApplicationConfig, LOCALE_ID, isDevMode, provideBrowserGlobalErrorListeners } from '@angular/core';
import { provideRouter, withComponentInputBinding, withInMemoryScrolling } from '@angular/router';
import { provideServiceWorker } from '@angular/service-worker';
import { lucideIcons, provideUiIcons, provideUiKit } from 'ic-angular-uikit';
import {
  Archive, ArrowLeft, Camera, Check, Copy, Download, Flashlight, House, Image, KeyRound, Layers, Library, LogOut, Minus, Moon, Pencil, Plus, RefreshCw, ScanLine, Search,
  ShieldCheck, SlidersHorizontal, Sun, Trash2, TriangleAlert, Upload, User, Users, X,
} from 'lucide';
import { routes } from './app.routes';
import { apiInterceptor } from './core/api.interceptor';

registerLocaleData(localeFr);

export const appConfig: ApplicationConfig = {
  providers: [
    provideBrowserGlobalErrorListeners(),
    { provide: LOCALE_ID, useValue: 'fr' },
    provideRouter(routes, withComponentInputBinding(), withInMemoryScrolling({ scrollPositionRestoration: 'enabled' })),
    provideHttpClient(
      withFetch(),
      // CSRF « double submit » : HttpClient recopie le cookie XSRF-TOKEN posé par Symfony
      // dans l'en-tête X-XSRF-TOKEN sur les requêtes POST/PUT/PATCH/DELETE same-origin.
      withXsrfConfiguration({ cookieName: 'XSRF-TOKEN', headerName: 'X-XSRF-TOKEN' }),
      withInterceptors([apiInterceptor]),
    ),
    provideUiKit({ defaultTheme: 'system', themes: ['light', 'dark'], storageKey: 'grimoire-theme' }),
    provideUiIcons(
      [
        lucideIcons({
          Archive, ArrowLeft, Camera, Check, Copy, Download, Flashlight, House, Image, KeyRound, Layers, Library, LogOut, Minus, Moon, Pencil, Plus, RefreshCw, ScanLine, Search,
          ShieldCheck, SlidersHorizontal, Sun, Trash2, TriangleAlert, Upload, User, Users, X,
        }),
      ],
      { defaultSet: 'lucide' },
    ),
    provideServiceWorker('ngsw-worker.js', { enabled: !isDevMode(), registrationStrategy: 'registerWhenStable:10000' }),
  ],
};
