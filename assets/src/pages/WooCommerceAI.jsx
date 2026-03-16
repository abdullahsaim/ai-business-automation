/**
 * WooCommerce AI Page stub – full feature set.
 */
import React, { useState, useEffect } from 'react';
import apiFetch from '@wordpress/api-fetch';

export default function WooCommerceAI({ notify, license }) {
    const [ tab, setTab ] = useState( 'products' );
    const [ productIds, setProductIds ] = useState( '' );
    const [ enhancing, setEnhancing ] = useState( false );
    const [ results, setResults ] = useState( null );
    const [ pendingReviews, setPendingReviews ] = useState( [] );
    const [ recoveryStats, setRecoveryStats ] = useState( null );

    useEffect( () => {
        apiFetch( { path: 'woo/reviews/pending' } ).then( r => setPendingReviews( r.data || [] ) ).catch( () => {} );
        apiFetch( { path: 'woo/cart-recovery/stats' } ).then( r => setRecoveryStats( r.data ) ).catch( () => {} );
    }, [] );

    const enhanceProducts = async () => {
        const ids = productIds.split( ',' ).map( s => parseInt( s.trim() ) ).filter( Boolean );
        if ( !ids.length ) { notify( 'Enter product IDs.', 'error' ); return; }
        setEnhancing( true );
        try {
            const res = await apiFetch( { path: 'woo/products/describe', method: 'POST', data: { product_ids: ids, save: true } } );
            setResults( res.data );
            notify( `Enhanced ${ ids.length } product(s)!` );
        } catch ( err ) {
            notify( err.message || 'Enhancement failed.', 'error' );
        } finally {
            setEnhancing( false ); }
    };

    return (
        <div className="aibawp-page">
            <div className="aibawp-page__header">
                <h1 className="aibawp-page__title">WooCommerce AI</h1>
                <p className="aibawp-page__subtitle">AI automation for your WooCommerce store</p>
            </div>

            { recoveryStats && (
                <div className="aibawp-stats-grid">
                    <div className="aibawp-stat-card">
                        <div className="aibawp-stat-card__icon" style={{ color: '#DC2626' }}>🛒</div>
                        <div className="aibawp-stat-card__body">
                            <div className="aibawp-stat-card__value">{ recoveryStats.total_abandoned }</div>
                            <div className="aibawp-stat-card__label">Abandoned Carts</div>
                        </div>
                    </div>
                    <div className="aibawp-stat-card">
                        <div className="aibawp-stat-card__icon" style={{ color: '#059669' }}>✅</div>
                        <div className="aibawp-stat-card__body">
                            <div className="aibawp-stat-card__value">{ recoveryStats.recovery_rate }%</div>
                            <div className="aibawp-stat-card__label">Recovery Rate</div>
                        </div>
                    </div>
                    <div className="aibawp-stat-card">
                        <div className="aibawp-stat-card__icon" style={{ color: '#D97706' }}>💰</div>
                        <div className="aibawp-stat-card__body">
                            <div className="aibawp-stat-card__value">${ recoveryStats.revenue_recovered?.toFixed( 2 ) || '0.00' }</div>
                            <div className="aibawp-stat-card__label">Revenue Recovered</div>
                        </div>
                    </div>
                </div>
            ) }

            <div className="aibawp-tabs">
                { [ [ 'products', '📦 Products' ], [ 'reviews', '⭐ Reviews' ], [ 'upsells', '🎯 Upsells' ] ].map( ( [ id, l ] ) => (
                    <button key={ id } className={ `aibawp-tab ${ tab === id ? 'aibawp-tab--active' : '' }` } onClick={ () => setTab( id ) }>{ l }</button>
                ) ) }
            </div>

            { tab === 'products' && (
                <div className="aibawp-card">
                    <h2 className="aibawp-card__title">AI Product Description Generator</h2>
                    <div className="aibawp-form">
                        <div className="aibawp-form-row">
                            <label className="aibawp-label">Product IDs (comma-separated)</label>
                            <input className="aibawp-input" value={ productIds } onChange={ e => setProductIds( e.target.value ) } placeholder="e.g. 123, 456, 789" />
                        </div>
                        <button className="aibawp-btn aibawp-btn--primary" onClick={ enhanceProducts } disabled={ enhancing }>
                            { enhancing ? '✨ Generating…' : '✨ Generate Descriptions (3 credits/product)' }
                        </button>
                    </div>
                    { results && (
                        <div className="aibawp-results">
                            { Object.entries( results ).map( ( [ id, r ] ) => (
                                <div key={ id } className="aibawp-result-item">
                                    <strong>Product #{ id }:</strong>
                                    { r.error ? <span className="aibawp-text-danger">{ r.error }</span> : <span className="aibawp-text-success">✅ Description updated</span> }
                                </div>
                            ) ) }
                        </div>
                    ) }
                </div>
            ) }

            { tab === 'reviews' && (
                <div className="aibawp-card">
                    <h2 className="aibawp-card__title">Pending Review Responses</h2>
                    { pendingReviews.length === 0 ? (
                        <p className="aibawp-empty">No pending review responses. Enable auto-respond in settings to generate responses automatically.</p>
                    ) : (
                        <table className="aibawp-table">
                            <thead><tr><th>Product</th><th>Rating</th><th>Review</th><th>Draft Response</th><th>Action</th></tr></thead>
                            <tbody>
                                { pendingReviews.map( r => (
                                    <tr key={ r.comment_ID }>
                                        <td>{ r.post_title }</td>
                                        <td>{ '⭐'.repeat( r.rating || 0 ) }</td>
                                        <td>{ r.comment_content?.slice( 0, 80 ) }…</td>
                                        <td>{ r.draft_reply?.slice( 0, 80 ) }…</td>
                                        <td>
                                            <button className="aibawp-btn aibawp-btn--xs aibawp-btn--primary" onClick={ async () => {
                                                try { await apiFetch( { path: `woo/reviews/${ r.comment_ID }/respond`, method: 'POST', data: { post_reply: true } } ); notify( 'Response posted!' ); setPendingReviews( p => p.filter( pr => pr.comment_ID !== r.comment_ID ) ); } catch { notify( 'Failed to post.', 'error' ); }
                                            } }>Post Reply</button>
                                        </td>
                                    </tr>
                                ) ) }
                            </tbody>
                        </table>
                    ) }
                </div>
            ) }

            { tab === 'upsells' && (
                <div className="aibawp-card">
                    <h2 className="aibawp-card__title">AI Upsell Recommendations</h2>
                    <p className="aibawp-text-muted">AI upsell recommendations are shown automatically on product pages. They are calculated based on order history and product similarities.</p>
                    <div className="aibawp-callout aibawp-callout--info">
                        💡 To test recommendations, enter a Product ID and click Preview.
                    </div>
                    <UpsellPreview notify={ notify } />
                </div>
            ) }
        </div>
    );
}

function UpsellPreview({ notify }) {
    const [ pid, setPid ] = useState( '' );
    const [ recs, setRecs ] = useState( null );
    const preview = async () => {
        if ( !pid ) return;
        try {
            const r = await apiFetch( { path: `woo/upsells/${ pid }?limit=3` } );
            setRecs( r.data );
        } catch { notify( 'Preview failed.', 'error' ); }
    };
    return (
        <div className="aibawp-form">
            <div className="aibawp-form-row-inline">
                <input className="aibawp-input" type="number" value={ pid } onChange={ e => setPid( e.target.value ) } placeholder="Product ID" />
                <button className="aibawp-btn aibawp-btn--secondary" onClick={ preview }>Preview Recommendations</button>
            </div>
            { recs && recs.map( ( r, i ) => <div key={ i } className="aibawp-callout">Product #{ r.product_id } – { r.reason }</div> ) }
        </div>
    );
}
