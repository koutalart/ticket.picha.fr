import {hydrateRoot} from "react-dom/client";
import {createBrowserRouter, matchRoutes, RouterProvider} from "react-router-dom";

import {router} from "./router";
import {App} from "./App";
import {queryClient} from "./utilites/queryClient";
import {
    dynamicActivateLocale,
    getClientLocale,
    getSupportedLocale,
    initCustomerAddressForm,
    setCustomerAddressForm,
} from "./locales.ts";
import {resolveCustomerAddressForm} from "./utilites/customerAddressForm.ts";
import {setupScrollManagement} from "./utilites/scrollManagement.ts";
import {getConfig} from "./utilites/config.ts";

declare global {
    interface Window {
        __REHYDRATED_STATE__?: unknown;
    }
}

const dehydratedState = window.__REHYDRATED_STATE__;

async function initClientApp() {
    const rawLocale = getClientLocale();
    const locale = getSupportedLocale(rawLocale);
    initCustomerAddressForm(document.documentElement.dataset.addressForm);
    await dynamicActivateLocale(locale);

    // Resolve lazy-loaded routes before hydration
    const matches = matchRoutes(router, window.location)?.filter((m) => m.route.lazy);
    if (matches && matches.length > 0) {
        await Promise.all(
            matches.map(async (m) => {
                const routeModule = await m.route.lazy?.();
                Object.assign(m.route, {...routeModule, lazy: undefined});
            })
        );
    }

    const browserRouter = createBrowserRouter(router);
    setupScrollManagement(browserRouter);

    const syncCustomerAddressForm = (pathname: string) => {
        resolveCustomerAddressForm(pathname, queryClient, window.__CUSTOM_DOMAIN_ORGANIZER__).then((form) => {
            if (window.location.pathname === pathname) {
                setCustomerAddressForm(form);
            }
        });
    };

    let lastPathname = window.location.pathname;
    browserRouter.subscribe((state) => {
        if (state.navigation.state !== "idle" || state.location.pathname === lastPathname) {
            return;
        }
        lastPathname = state.location.pathname;
        syncCustomerAddressForm(state.location.pathname);
        if (state.historyAction === "PUSH" && !state.location.hash) {
            window.scrollTo(0, 0);
        }
    });

    hydrateRoot(
        document.getElementById("app") as HTMLElement,
        <App queryClient={queryClient} locale={rawLocale} dehydratedState={dehydratedState}>
            <RouterProvider router={browserRouter}/>
        </App>
    );
}

function initErrorReporting() {
    const dsn = getConfig("VITE_SENTRY_DSN");
    if (!dsn) {
        return;
    }
    import("@sentry/react").then((Sentry) => {
        Sentry.init({
            dsn,
            environment: "production",
            sampleRate: 1,
            tracesSampleRate: 0,
            sendDefaultPii: false,
            ignoreErrors: ["ResizeObserver loop", "Non-Error promise rejection captured", "Load failed", "Failed to fetch"],
        });
    }).catch(() => undefined);
}

initClientApp().finally(initErrorReporting);
