/**
 * Shared UI Components
 * All components follow the AIBAWP design system defined in admin.css
 */

import React, { useState, useEffect, useRef } from 'react';

// ── Button ─────────────────────────────────────────────────────────────────
export function Button( {
    children,
    variant = 'primary',
    size = 'md',
    disabled = false,
    loading = false,
    onClick,
    type = 'button',
    className = '',
    ...props
} ) {
    const cls = [
        'aibawp-btn',
        `aibawp-btn--${ variant }`,
        size !== 'md' ? `aibawp-btn--${ size }` : '',
        className,
    ].filter( Boolean ).join( ' ' );

    return (
        <button
            type={ type }
            className={ cls }
            disabled={ disabled || loading }
            onClick={ onClick }
            { ...props }
        >
            { loading && <Spinner size="sm" color="inherit" /> }
            { children }
        </button>
    );
}

// ── Spinner ────────────────────────────────────────────────────────────────
export function Spinner( { size = 'md', color = '' } ) {
    const cls = [
        'aibawp-spinner',
        size !== 'md' ? `aibawp-spinner--${ size }` : '',
    ].filter( Boolean ).join( ' ' );

    const style = color && color !== 'inherit'
        ? { borderTopColor: color }
        : color === 'inherit'
            ? { borderTopColor: 'currentColor' }
            : {};

    return <div className={ cls } style={ style } aria-hidden="true" />;
}

// ── Modal ──────────────────────────────────────────────────────────────────
export function Modal( {
    open,
    onClose,
    title,
    children,
    footer,
    size = 'md',
    closeOnOverlay = true,
} ) {
    const overlayRef = useRef( null );

    useEffect( () => {
        if ( ! open ) return;

        const handler = ( e ) => {
            if ( e.key === 'Escape' ) onClose?.();
        };

        document.addEventListener( 'keydown', handler );
        return () => document.removeEventListener( 'keydown', handler );
    }, [ open, onClose ] );

    if ( ! open ) return null;

    const widthMap = { sm: 380, md: 520, lg: 720, xl: 900 };

    return (
        <div
            className="aibawp-modal-overlay"
            ref={ overlayRef }
            onClick={ ( e ) => {
                if ( closeOnOverlay && e.target === overlayRef.current ) onClose?.();
            } }
            role="dialog"
            aria-modal="true"
            aria-labelledby="aibawp-modal-title"
        >
            <div
                className="aibawp-modal"
                style={ { maxWidth: widthMap[ size ] || 520 } }
            >
                <div className="aibawp-modal__header">
                    <h2 id="aibawp-modal-title" style={ { margin: 0, fontSize: 18 } }>
                        { title }
                    </h2>
                    <button
                        className="aibawp-modal__close"
                        onClick={ onClose }
                        aria-label="Close modal"
                    >
                        ✕
                    </button>
                </div>

                <div className="aibawp-modal__body" style={ { padding: '4px 0 8px' } }>
                    { children }
                </div>

                { footer && (
                    <div className="aibawp-modal__footer">
                        { footer }
                    </div>
                ) }
            </div>
        </div>
    );
}

// ── Table ──────────────────────────────────────────────────────────────────
export function Table( {
    columns,
    data,
    loading = false,
    emptyMessage = 'No data found.',
    onRowClick,
    compact = false,
} ) {
    if ( loading ) {
        return (
            <div className="aibawp-loading">
                <Spinner /> Loading…
            </div>
        );
    }

    if ( ! data || data.length === 0 ) {
        return <p className="aibawp-empty">{ emptyMessage }</p>;
    }

    return (
        <div style={ { overflowX: 'auto' } }>
            <table className={ `aibawp-table${ compact ? ' aibawp-table--compact' : '' }` }>
                <thead>
                    <tr>
                        { columns.map( ( col ) => (
                            <th key={ col.key || col.label }>{ col.label }</th>
                        ) ) }
                    </tr>
                </thead>
                <tbody>
                    { data.map( ( row, i ) => (
                        <tr
                            key={ row.id || i }
                            onClick={ onRowClick ? () => onRowClick( row ) : undefined }
                            style={ onRowClick ? { cursor: 'pointer' } : {} }
                        >
                            { columns.map( ( col ) => (
                                <td key={ col.key || col.label }>
                                    { col.render
                                        ? col.render( row[ col.key ], row )
                                        : row[ col.key ] ?? '—'
                                    }
                                </td>
                            ) ) }
                        </tr>
                    ) ) }
                </tbody>
            </table>
        </div>
    );
}

// ── Badge ──────────────────────────────────────────────────────────────────
export function Badge( { children, variant = 'default' } ) {
    return (
        <span className={ `aibawp-badge${ variant !== 'default' ? ` aibawp-badge--${ variant }` : '' }` }>
            { children }
        </span>
    );
}

// ── Form components ────────────────────────────────────────────────────────
export function FormRow( { label, children, hint, required = false } ) {
    return (
        <div className="aibawp-form-row">
            { label && (
                <label className="aibawp-label">
                    { label }
                    { required && <span style={ { color: '#DC2626', marginLeft: 3 } }>*</span> }
                </label>
            ) }
            { children }
            { hint && (
                <span style={ { fontSize: 12, color: '#64748B', marginTop: 4 } }>{ hint }</span>
            ) }
        </div>
    );
}

export function Input( { className = '', error = false, ...props } ) {
    return (
        <input
            className={ `aibawp-input${ error ? ' aibawp-input--error' : '' } ${ className }` }
            { ...props }
        />
    );
}

export function Select( { className = '', children, ...props } ) {
    return (
        <select className={ `aibawp-select ${ className }` } { ...props }>
            { children }
        </select>
    );
}

export function Textarea( { className = '', ...props } ) {
    return (
        <textarea className={ `aibawp-textarea ${ className }` } { ...props } />
    );
}

// ── Alert / Callout ────────────────────────────────────────────────────────
export function Alert( { type = 'info', children, onDismiss } ) {
    return (
        <div className={ `aibawp-callout aibawp-callout--${ type }` }>
            <div style={ { display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start', gap: 8 } }>
                <div>{ children }</div>
                { onDismiss && (
                    <button
                        onClick={ onDismiss }
                        style={ { background: 'none', border: 'none', cursor: 'pointer', fontSize: 14, lineHeight: 1, padding: 0, color: 'inherit', opacity: .7 } }
                        aria-label="Dismiss"
                    >
                        ✕
                    </button>
                ) }
            </div>
        </div>
    );
}

// ── Card ───────────────────────────────────────────────────────────────────
export function Card( { title, children, action, className = '' } ) {
    return (
        <div className={ `aibawp-card ${ className }` }>
            { ( title || action ) && (
                <div className="aibawp-card__header">
                    { title && <h2 className="aibawp-card__title">{ title }</h2> }
                    { action }
                </div>
            ) }
            { children }
        </div>
    );
}

// ── Tabs ───────────────────────────────────────────────────────────────────
export function Tabs( { tabs, active, onChange } ) {
    return (
        <div className="aibawp-tabs">
            { tabs.map( ( tab ) => (
                <button
                    key={ tab.id }
                    className={ `aibawp-tab${ active === tab.id ? ' aibawp-tab--active' : '' }` }
                    onClick={ () => onChange( tab.id ) }
                    disabled={ tab.disabled }
                >
                    { tab.icon && <span>{ tab.icon } </span> }
                    { tab.label }
                    { tab.badge !== undefined && (
                        <Badge variant={ tab.badge > 0 ? 'warning' : 'default' }>{ tab.badge }</Badge>
                    ) }
                </button>
            ) ) }
        </div>
    );
}

// ── Stat card ──────────────────────────────────────────────────────────────
export function StatCard( { label, value, icon, color = '#1A56DB', change, trend } ) {
    return (
        <div className="aibawp-stat-card">
            { icon && (
                <div className="aibawp-stat-card__icon" style={ { color } }>{ icon }</div>
            ) }
            <div className="aibawp-stat-card__body">
                <div className="aibawp-stat-card__value">{ value }</div>
                <div className="aibawp-stat-card__label">{ label }</div>
                { change !== undefined && (
                    <div className={ `aibawp-stat-card__change aibawp-stat-card__change--${ change >= 0 ? 'up' : 'down' }` }>
                        { change >= 0 ? '↑' : '↓' } { Math.abs( change ) }%
                    </div>
                ) }
            </div>
        </div>
    );
}

// ── Pagination ─────────────────────────────────────────────────────────────
export function Pagination( { page, perPage, total, onChange } ) {
    const totalPages = Math.ceil( total / perPage );
    if ( totalPages <= 1 ) return null;

    return (
        <div style={ { display: 'flex', alignItems: 'center', gap: 8, justifyContent: 'flex-end', padding: '12px 0' } }>
            <Button
                variant="ghost"
                size="sm"
                disabled={ page <= 1 }
                onClick={ () => onChange( page - 1 ) }
            >
                ← Prev
            </Button>
            <span style={ { fontSize: 13, color: '#64748B' } }>
                Page { page } of { totalPages }
            </span>
            <Button
                variant="ghost"
                size="sm"
                disabled={ page >= totalPages }
                onClick={ () => onChange( page + 1 ) }
            >
                Next →
            </Button>
        </div>
    );
}

// ── Credit cost indicator ──────────────────────────────────────────────────
export function CreditCost( { credits, label = '' } ) {
    return (
        <span style={ { fontSize: 12, color: '#64748B', display: 'inline-flex', alignItems: 'center', gap: 4 } }>
            ⚡ { credits } credit{ credits !== 1 ? 's' : '' }{ label ? ` · ${ label }` : '' }
        </span>
    );
}

// ── Pro gate wrapper ───────────────────────────────────────────────────────
export function ProGate( { children, license, feature = '' } ) {
    if ( license?.valid ) {
        return children;
    }

    return (
        <div style={ {
            position: 'relative',
            filter: 'blur(2px)',
            pointerEvents: 'none',
            userSelect: 'none',
        } }>
            { children }
            <div style={ {
                position: 'absolute',
                inset: 0,
                display: 'flex',
                alignItems: 'center',
                justifyContent: 'center',
                background: 'rgba(255,255,255,.85)',
                borderRadius: 8,
                filter: 'none',
            } }>
                <div style={ { textAlign: 'center' } }>
                    <div style={ { fontSize: 28, marginBottom: 8 } }>🔒</div>
                    <p style={ { fontSize: 14, fontWeight: 600, marginBottom: 12 } }>
                        { feature ? `${ feature } requires Pro` : 'Pro feature' }
                    </p>
                    <a
                        href="https://aibawp.com/pricing"
                        target="_blank"
                        rel="noreferrer"
                        className="aibawp-btn aibawp-btn--primary aibawp-btn--sm"
                        style={ { filter: 'none', pointerEvents: 'all' } }
                    >
                        Upgrade to Pro
                    </a>
                </div>
            </div>
        </div>
    );
}

// ── useApi hook ────────────────────────────────────────────────────────────
import apiFetch from '@wordpress/api-fetch';

export function useApi( path, options = {} ) {
    const [ data, setData ]       = useState( null );
    const [ loading, setLoading ] = useState( true );
    const [ error, setError ]     = useState( null );

    const { deps = [], skip = false } = options;

    useEffect( () => {
        if ( skip ) { setLoading( false ); return; }

        let cancelled = false;
        setLoading( true );
        setError( null );

        apiFetch( { path } )
            .then( ( res ) => {
                if ( ! cancelled ) {
                    setData( res.data ?? res );
                    setLoading( false );
                }
            } )
            .catch( ( err ) => {
                if ( ! cancelled ) {
                    setError( err.message || 'An error occurred.' );
                    setLoading( false );
                }
            } );

        return () => { cancelled = true; };
    }, [ path, skip, ...deps ] ); // eslint-disable-line

    return { data, loading, error, setData };
}

// ── useNotify hook ─────────────────────────────────────────────────────────
export function useNotify() {
    return window.aibawpNotify || ( ( msg, type ) => console.log( `[${ type }] ${ msg }` ) );
}

export default {
    Button, Spinner, Modal, Table, Badge,
    FormRow, Input, Select, Textarea,
    Alert, Card, Tabs, StatCard, Pagination,
    CreditCost, ProGate, useApi, useNotify,
};
