/**
 * AI Business Automation – React Admin SPA Entry Point
 * Renders the full dashboard inside #aibawp-root
 */

import React, { useState, useEffect, useCallback, Suspense } from 'react';
import { createRoot } from 'react-dom/client';
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';

// ── Lazy-loaded page components ────────────────────────────────────────────
const Dashboard       = React.lazy( () => import( './pages/Dashboard' ) );
const ContentAI       = React.lazy( () => import( './pages/ContentAI' ) );
const SEOTools        = React.lazy( () => import( './pages/SEOTools' ) );
const Chatbot         = React.lazy( () => import( './pages/Chatbot' ) );
const WooCommerceAI   = React.lazy( () => import( './pages/WooCommerceAI' ) );
const Automations     = React.lazy( () => import( './pages/Automations' ) );
const Marketing       = React.lazy( () => import( './pages/Marketing' ) );
const Analytics       = React.lazy( () => import( './pages/Analytics' ) );
const Settings        = React.lazy( () => import( './pages/Settings' ) );

// ── Read config injected by PHP ────────────────────────────────────────────
const rootEl    = document.getElementById( 'aibawp-root' );
const config    = window.aibawpConfig || {};
const initPage  = rootEl?.dataset?.page || 'dashboard';

// Configure apiFetch nonce.
apiFetch.use( apiFetch.createNonceMiddleware( config.nonce ) );
apiFetch.use( apiFetch.createRootURLMiddleware( config.apiBase ) );

// ── Navigation config ──────────────────────────────────────────────────────
const NAV_ITEMS = [
    { id: 'dashboard',    label: 'Dashboard',      icon: '🏠', cap: 'edit_posts' },
    { id: 'content',      label: 'Content AI',     icon: '✍️',  cap: 'edit_posts' },
    { id: 'seo',          label: 'SEO Tools',      icon: '🔍', cap: 'edit_posts' },
    { id: 'chatbot',      label: 'AI Chatbot',     icon: '🤖', cap: 'edit_posts' },
    { id: 'woocommerce',  label: 'WooCommerce AI', icon: '🛒', cap: 'manage_woocommerce', requiresWoo: true },
    { id: 'automation',   label: 'Automations',    icon: '⚡', cap: 'manage_options' },
    { id: 'marketing',    label: 'Marketing',      icon: '📢', cap: 'edit_posts' },
    { id: 'analytics',    label: 'Analytics',      icon: '📊', cap: 'edit_posts' },
    { id: 'settings',     label: 'Settings',       icon: '⚙️',  cap: 'manage_options' },
];

const PAGE_MAP = {
    dashboard:   Dashboard,
    content:     ContentAI,
    seo:         SEOTools,
    chatbot:     Chatbot,
    woocommerce: WooCommerceAI,
    automation:  Automations,
    marketing:   Marketing,
    analytics:   Analytics,
    settings:    Settings,
};

// ── Notification component ─────────────────────────────────────────────────
function Notification({ notifications, dismiss }) {
    return (
        <div className="aibawp-notifications" aria-live="polite">
            { notifications.map( n => (
                <div key={ n.id } className={ `aibawp-notification aibawp-notification--${ n.type }` }>
                    <span>{ n.message }</span>
                    <button onClick={ () => dismiss( n.id ) } aria-label="Dismiss">✕</button>
                </div>
            ) ) }
        </div>
    );
}

// ── Credit usage bar ───────────────────────────────────────────────────────
function CreditBar({ credits, total }) {
    const pct  = total > 0 ? Math.round( ( credits / total ) * 100 ) : 0;
    const cls  = pct > 50 ? 'good' : pct > 20 ? 'warning' : 'danger';
    return (
        <div className="aibawp-credit-bar">
            <div className="aibawp-credit-bar__label">
                <span>AI Credits</span>
                <span>{ credits.toLocaleString() } / { total.toLocaleString() }</span>
            </div>
            <div className="aibawp-credit-bar__track">
                <div
                    className={ `aibawp-credit-bar__fill aibawp-credit-bar__fill--${ cls }` }
                    style={ { width: `${ pct }%` } }
                />
            </div>
        </div>
    );
}

// ── Upgrade banner ────────────────────────────────────────────────────────
function UpgradeBanner({ tier }) {
    if ( tier !== 'free' ) return null;
    return (
        <div className="aibawp-upgrade-banner">
            <span>🚀 <strong>Upgrade to Pro</strong> for unlimited AI generation, chatbot training, and marketing automation.</span>
            <a href="https://aibawp.com/pricing" target="_blank" rel="noreferrer" className="aibawp-btn aibawp-btn--sm aibawp-btn--primary">
                Upgrade Now
            </a>
        </div>
    );
}

// ── Loading fallback ──────────────────────────────────────────────────────
function PageLoader() {
    return (
        <div className="aibawp-page-loader">
            <div className="aibawp-spinner aibawp-spinner--lg" />
            <p>Loading module…</p>
        </div>
    );
}

// ── App Shell ─────────────────────────────────────────────────────────────
function App() {
    const [ activePage, setActivePage ] = useState( initPage );
    const [ notifications, setNotifications ] = useState( [] );
    const [ sidebarOpen, setSidebarOpen ] = useState( true );
    const [ license ] = useState( config.license || { tier: 'free', credits: 0, creditsTotal: 500 } );
    const [ modules ] = useState( config.modules || {} );

    // Allow page navigation from child components.
    useEffect( () => {
        window.aibawpNavigate = ( page ) => setActivePage( page );
        return () => { delete window.aibawpNavigate; };
    }, [] );

    // Expose notify function globally.
    const notify = useCallback( ( message, type = 'success' ) => {
        const id = Date.now();
        setNotifications( prev => [ ...prev, { id, message, type } ] );
        setTimeout( () => setNotifications( prev => prev.filter( n => n.id !== id ) ), 4000 );
    }, [] );

    useEffect( () => {
        window.aibawpNotify = notify;
        return () => { delete window.aibawpNotify; };
    }, [ notify ] );

    const dismiss = ( id ) => setNotifications( prev => prev.filter( n => n.id !== id ) );

    const PageComponent = PAGE_MAP[ activePage ] || Dashboard;

    const visibleNav = NAV_ITEMS.filter( item => {
        if ( item.requiresWoo && ! modules.woocommerceAi ) return false;
        return true;
    } );

    return (
        <div className={ `aibawp-app ${ sidebarOpen ? 'aibawp-app--sidebar-open' : '' }` }>
            { /* ── Sidebar ── */ }
            <aside className="aibawp-sidebar">
                <div className="aibawp-sidebar__header">
                    <div className="aibawp-sidebar__logo">
                        <span className="aibawp-logo-icon">⚡</span>
                        <span className="aibawp-logo-text">AI Automation</span>
                    </div>
                    <button
                        className="aibawp-sidebar__toggle"
                        onClick={ () => setSidebarOpen( v => !v ) }
                        aria-label="Toggle sidebar"
                    >
                        { sidebarOpen ? '◀' : '▶' }
                    </button>
                </div>

                <nav className="aibawp-sidebar__nav" aria-label="Main navigation">
                    { visibleNav.map( item => (
                        <button
                            key={ item.id }
                            className={ `aibawp-nav-item ${ activePage === item.id ? 'aibawp-nav-item--active' : '' }` }
                            onClick={ () => setActivePage( item.id ) }
                            title={ ! sidebarOpen ? item.label : undefined }
                        >
                            <span className="aibawp-nav-item__icon">{ item.icon }</span>
                            <span className="aibawp-nav-item__label">{ item.label }</span>
                        </button>
                    ) ) }
                </nav>

                <div className="aibawp-sidebar__footer">
                    <CreditBar credits={ license.credits } total={ license.creditsTotal } />
                    <div className="aibawp-tier-badge aibawp-tier-badge--{ license.tier }">
                        { license.tier.toUpperCase() }
                    </div>
                </div>
            </aside>

            { /* ── Main content ── */ }
            <main className="aibawp-main">
                <UpgradeBanner tier={ license.tier } />
                <Notification notifications={ notifications } dismiss={ dismiss } />

                <Suspense fallback={ <PageLoader /> }>
                    <PageComponent
                        config={ config }
                        license={ license }
                        modules={ modules }
                        notify={ notify }
                        navigate={ setActivePage }
                    />
                </Suspense>
            </main>
        </div>
    );
}

// ── Mount ──────────────────────────────────────────────────────────────────
if ( rootEl ) {
    const root = createRoot( rootEl );
    root.render( <App /> );
}
