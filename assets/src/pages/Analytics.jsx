/**
 * Analytics Page
 */
import React, { useState, useEffect } from 'react';
import apiFetch from '@wordpress/api-fetch';
import { LineChart, Line, BarChart, Bar, XAxis, YAxis, CartesianGrid, Tooltip, ResponsiveContainer } from 'recharts';

export default function Analytics({ notify, license }) {
    const [ dashboard, setDashboard ] = useState( null );
    const [ insights, setInsights ]   = useState( null );
    const [ forecast, setForecast ]   = useState( null );
    const [ content, setContent ]     = useState( [] );
    const [ loading, setLoading ]     = useState( true );
    const [ days, setDays ]           = useState( 30 );

    useEffect( () => {
        setLoading( true );
        Promise.all( [
            apiFetch( { path: `analytics/dashboard?days=${ days }` } ).then( r => setDashboard( r.data ) ).catch( () => {} ),
            apiFetch( { path: `analytics/content/performance?limit=10` } ).then( r => setContent( r.data || [] ) ).catch( () => {} ),
            license.valid ? apiFetch( { path: `analytics/insights?days=${ days }` } ).then( r => setInsights( r.data ) ).catch( () => {} ) : Promise.resolve(),
            license.valid ? apiFetch( { path: `analytics/forecast/sales?months=3` } ).then( r => setForecast( r.data ) ).catch( () => {} ) : Promise.resolve(),
        ] ).finally( () => setLoading( false ) );
    }, [ days, license.valid ] );

    return (
        <div className="aibawp-page">
            <div className="aibawp-page__header">
                <div>
                    <h1 className="aibawp-page__title">Analytics & Insights</h1>
                    <p className="aibawp-page__subtitle">AI-powered business intelligence</p>
                </div>
                <select className="aibawp-select" value={ days } onChange={ e => setDays( Number( e.target.value ) ) }>
                    <option value={ 7 }>7 days</option>
                    <option value={ 30 }>30 days</option>
                    <option value={ 90 }>90 days</option>
                </select>
            </div>

            { loading ? <div className="aibawp-loading">Loading analytics…</div> : <>

                { /* KPIs */ }
                <div className="aibawp-stats-grid">
                    { [
                        [ 'Page Views', dashboard?.page_views, '👁️', '#1A56DB' ],
                        [ 'Conversions', dashboard?.conversions, '✅', '#059669' ],
                        [ 'Leads', dashboard?.leads, '🎯', '#7C3AED' ],
                        [ 'Revenue', `$${ dashboard?.revenue?.toFixed( 2 ) || '0.00' }`, '💰', '#D97706' ],
                    ].map( ( [ label, value, icon, color ] ) => (
                        <div key={ label } className="aibawp-stat-card">
                            <div className="aibawp-stat-card__icon" style={ { color } }>{ icon }</div>
                            <div className="aibawp-stat-card__body">
                                <div className="aibawp-stat-card__value">{ typeof value === 'number' ? value.toLocaleString() : value }</div>
                                <div className="aibawp-stat-card__label">{ label }</div>
                            </div>
                        </div>
                    ) ) }
                </div>

                { /* Traffic chart */ }
                { dashboard?.traffic_by_day?.length > 0 && (
                    <div className="aibawp-card">
                        <h2 className="aibawp-card__title">Traffic Over Time</h2>
                        <ResponsiveContainer width="100%" height={ 200 }>
                            <LineChart data={ dashboard.traffic_by_day }>
                                <CartesianGrid strokeDasharray="3 3" stroke="#E2E8F0" />
                                <XAxis dataKey="date" tick={ { fontSize: 11 } } />
                                <YAxis tick={ { fontSize: 11 } } />
                                <Tooltip />
                                <Line type="monotone" dataKey="views" stroke="#1A56DB" strokeWidth={ 2 } dot={ false } />
                            </LineChart>
                        </ResponsiveContainer>
                    </div>
                ) }

                <div className="aibawp-two-col">
                    { /* AI Insights */ }
                    <div className="aibawp-card">
                        <h2 className="aibawp-card__title">AI Business Insights</h2>
                        { !license.valid ? (
                            <div className="aibawp-upgrade-prompt">🔒 Requires Pro. <a href="https://aibawp.com/pricing" target="_blank" rel="noreferrer">Upgrade →</a></div>
                        ) : insights ? (
                            <>
                                <p>{ insights.summary }</p>
                                <h4 style={ { marginTop: 16 } }>Recommendations</h4>
                                { ( insights.recommendations || [] ).map( ( r, i ) => (
                                    <div key={ i } className="aibawp-insight-card">💡 { r }</div>
                                ) ) }
                            </>
                        ) : <div className="aibawp-loading">Generating…</div> }
                    </div>

                    { /* Sales Forecast */ }
                    <div className="aibawp-card">
                        <h2 className="aibawp-card__title">Sales Forecast (3 months)</h2>
                        { !license.valid ? (
                            <div className="aibawp-upgrade-prompt">🔒 Requires Pro. <a href="https://aibawp.com/pricing" target="_blank" rel="noreferrer">Upgrade →</a></div>
                        ) : forecast?.forecast?.length > 0 ? (
                            <>
                                <ResponsiveContainer width="100%" height={ 160 }>
                                    <BarChart data={ forecast.forecast }>
                                        <CartesianGrid strokeDasharray="3 3" stroke="#E2E8F0" />
                                        <XAxis dataKey="month" tick={ { fontSize: 11 } } />
                                        <YAxis tick={ { fontSize: 11 } } />
                                        <Tooltip />
                                        <Bar dataKey="mid" fill="#1A56DB" radius={ [ 4, 4, 0, 0 ] } name="Forecast" />
                                    </BarChart>
                                </ResponsiveContainer>
                                { ( forecast.trends || [] ).map( ( t, i ) => <p key={ i } className="aibawp-text-muted aibawp-small">📈 { t }</p> ) }
                            </>
                        ) : <div className="aibawp-loading">Loading…</div> }
                    </div>
                </div>

                { /* Content Performance */ }
                { content.length > 0 && (
                    <div className="aibawp-card">
                        <h2 className="aibawp-card__title">Top Content Performance</h2>
                        <table className="aibawp-table">
                            <thead><tr><th>Post</th><th>Views</th><th>SEO Score</th><th>Published</th></tr></thead>
                            <tbody>
                                { content.map( p => (
                                    <tr key={ p.ID }>
                                        <td><a href={ `post.php?post=${ p.ID }&action=edit` } target="_blank" rel="noreferrer">{ p.post_title }</a></td>
                                        <td><strong>{ p.view_count || 0 }</strong></td>
                                        <td>
                                            { p.seo_score ? <span className="aibawp-score-badge" style={ { background: p.seo_score >= 80 ? '#059669' : p.seo_score >= 60 ? '#D97706' : '#DC2626' } }>{ p.seo_score }</span> : '—' }
                                        </td>
                                        <td>{ new Date( p.post_date ).toLocaleDateString() }</td>
                                    </tr>
                                ) ) }
                            </tbody>
                        </table>
                    </div>
                ) }
            </> }
        </div>
    );
}


/**
 * Marketing Page
 */
export function Marketing({ notify, license }) {
    const [ tab, setTab ] = useState( 'social' );
    const [ scheduled, setScheduled ] = useState( [] );
    const [ campaigns, setCampaigns ] = useState( [] );

    useEffect( () => {
        apiFetch( { path: 'marketing/social?limit=20' } ).then( r => setScheduled( r.data || [] ) ).catch( () => {} );
        apiFetch( { path: 'marketing/campaigns?limit=20' } ).then( r => setCampaigns( r.data || [] ) ).catch( () => {} );
    }, [] );

    return (
        <div className="aibawp-page">
            <div className="aibawp-page__header">
                <h1 className="aibawp-page__title">Marketing</h1>
                <p className="aibawp-page__subtitle">AI social media, email campaigns, and ad copy</p>
            </div>

            <div className="aibawp-tabs">
                { [ [ 'social', '📢 Social Media' ], [ 'email', '📧 Email Campaigns' ], [ 'ads', '🎯 Ad Copy' ] ].map( ( [ id, l ] ) => (
                    <button key={ id } className={ `aibawp-tab ${ tab === id ? 'aibawp-tab--active' : '' }` } onClick={ () => setTab( id ) }>{ l }</button>
                ) ) }
            </div>

            { tab === 'social' && (
                <div className="aibawp-card">
                    <div className="aibawp-card__header">
                        <h2 className="aibawp-card__title">Scheduled Posts</h2>
                        <CreateSocialPostButton notify={ notify } onCreated={ p => setScheduled( s => [ p, ...s ] ) } />
                    </div>
                    { scheduled.length === 0 ? (
                        <p className="aibawp-empty">No scheduled posts. Create one to get started!</p>
                    ) : (
                        <table className="aibawp-table">
                            <thead><tr><th>Platform</th><th>Content</th><th>Scheduled</th><th>Status</th></tr></thead>
                            <tbody>
                                { scheduled.map( p => (
                                    <tr key={ p.id }>
                                        <td><span className="aibawp-badge">{ p.platform }</span></td>
                                        <td>{ p.content?.slice( 0, 80 ) }…</td>
                                        <td>{ new Date( p.scheduled_at ).toLocaleString() }</td>
                                        <td><span className={ `aibawp-badge aibawp-badge--${ p.status === 'posted' ? 'success' : 'default' }` }>{ p.status }</span></td>
                                    </tr>
                                ) ) }
                            </tbody>
                        </table>
                    ) }
                </div>
            ) }

            { tab === 'email' && (
                <div className="aibawp-card">
                    <h2 className="aibawp-card__title">Email Campaigns</h2>
                    { campaigns.length === 0 ? (
                        <p className="aibawp-empty">No campaigns yet.</p>
                    ) : (
                        <table className="aibawp-table">
                            <thead><tr><th>Name</th><th>Subject</th><th>Status</th><th>Opens</th></tr></thead>
                            <tbody>
                                { campaigns.map( c => (
                                    <tr key={ c.id }>
                                        <td>{ c.name }</td>
                                        <td>{ c.subject }</td>
                                        <td><span className={ `aibawp-badge aibawp-badge--${ c.status === 'sent' ? 'success' : 'default' }` }>{ c.status }</span></td>
                                        <td>{ c.open_count }</td>
                                    </tr>
                                ) ) }
                            </tbody>
                        </table>
                    ) }
                </div>
            ) }

            { tab === 'ads' && <AdCopyGenerator notify={ notify } /> }
        </div>
    );
}
export { Marketing as MarketingPage };

function CreateSocialPostButton({ notify, onCreated }) {
    const [ open, setOpen ] = useState( false );
    const [ form, setForm ] = useState( { platform: 'facebook', post_id: '', ai_generate: true } );
    const [ saving, setSaving ] = useState( false );

    const create = async () => {
        setSaving( true );
        try {
            const res = await apiFetch( { path: 'marketing/social', method: 'POST', data: form } );
            notify( 'Social post scheduled!' );
            onCreated( { id: res.data.id, platform: form.platform, content: '(AI generated)', scheduled_at: new Date().toISOString(), status: 'pending' } );
            setOpen( false );
        } catch ( err ) { notify( err.message || 'Failed.', 'error' ); }
        finally { setSaving( false ); }
    };

    return (
        <>
            <button className="aibawp-btn aibawp-btn--sm aibawp-btn--primary" onClick={ () => setOpen( true ) }>+ Schedule Post</button>
            { open && (
                <div className="aibawp-modal-overlay">
                    <div className="aibawp-modal">
                        <div className="aibawp-modal__header"><h2>Schedule Social Post</h2><button onClick={ () => setOpen( false ) }>✕</button></div>
                        <div className="aibawp-form">
                            <div className="aibawp-form-row">
                                <label className="aibawp-label">Platform</label>
                                <select className="aibawp-select" value={ form.platform } onChange={ e => setForm( f => ( { ...f, platform: e.target.value } ) ) }>
                                    { [ 'facebook', 'instagram', 'linkedin', 'twitter' ].map( p => <option key={ p } value={ p }>{ p }</option> ) }
                                </select>
                            </div>
                            <div className="aibawp-form-row">
                                <label className="aibawp-label">Post ID (generates content from post)</label>
                                <input className="aibawp-input" type="number" value={ form.post_id } onChange={ e => setForm( f => ( { ...f, post_id: e.target.value } ) ) } placeholder="WordPress post ID" />
                            </div>
                        </div>
                        <div className="aibawp-modal__footer">
                            <button className="aibawp-btn aibawp-btn--ghost" onClick={ () => setOpen( false ) }>Cancel</button>
                            <button className="aibawp-btn aibawp-btn--primary" onClick={ create } disabled={ saving }>{ saving ? 'Creating…' : 'Schedule with AI (4 credits)' }</button>
                        </div>
                    </div>
                </div>
            ) }
        </>
    );
}

function AdCopyGenerator({ notify }) {
    const [ form, setForm ] = useState( { platform: 'google', product: '', benefit: '', audience: '', offer: '' } );
    const [ result, setResult ] = useState( null );
    const [ loading, setLoading ] = useState( false );

    const generate = async () => {
        setLoading( true );
        try {
            const res = await apiFetch( { path: 'marketing/ad-copy', method: 'POST', data: form } );
            setResult( res.data );
            notify( 'Ad copy generated!' );
        } catch { notify( 'Generation failed.', 'error' ); }
        finally { setLoading( false ); }
    };

    const upd = ( k, v ) => setForm( f => ( { ...f, [ k ]: v } ) );

    return (
        <div className="aibawp-card">
            <h2 className="aibawp-card__title">AI Ad Copy Generator</h2>
            <div className="aibawp-form">
                <div className="aibawp-form-grid-2">
                    <div className="aibawp-form-row">
                        <label className="aibawp-label">Platform</label>
                        <select className="aibawp-select" value={ form.platform } onChange={ e => upd( 'platform', e.target.value ) }>
                            { [ 'google', 'meta', 'linkedin' ].map( p => <option key={ p } value={ p }>{ p.charAt(0).toUpperCase() + p.slice(1) } Ads</option> ) }
                        </select>
                    </div>
                    <div className="aibawp-form-row">
                        <label className="aibawp-label">Product / Service</label>
                        <input className="aibawp-input" value={ form.product } onChange={ e => upd( 'product', e.target.value ) } placeholder="e.g. AI WordPress Plugin" />
                    </div>
                    <div className="aibawp-form-row">
                        <label className="aibawp-label">Key Benefit</label>
                        <input className="aibawp-input" value={ form.benefit } onChange={ e => upd( 'benefit', e.target.value ) } placeholder="e.g. Save 10 hours/week on content creation" />
                    </div>
                    <div className="aibawp-form-row">
                        <label className="aibawp-label">Target Audience</label>
                        <input className="aibawp-input" value={ form.audience } onChange={ e => upd( 'audience', e.target.value ) } placeholder="e.g. WordPress site owners" />
                    </div>
                </div>
                <button className="aibawp-btn aibawp-btn--primary" onClick={ generate } disabled={ loading }>
                    { loading ? '🎯 Generating…' : '🎯 Generate Ad Copy (5 credits)' }
                </button>
            </div>
            { result && (
                <div className="aibawp-ad-result">
                    { result.headlines && (
                        <>
                            <h4>Headlines</h4>
                            { result.headlines.map( ( h, i ) => <div key={ i } className="aibawp-ad-headline">{ h }</div> ) }
                        </>
                    ) }
                    { result.descriptions && (
                        <>
                            <h4>Descriptions</h4>
                            { result.descriptions.map( ( d, i ) => <div key={ i } className="aibawp-ad-desc">{ d }</div> ) }
                        </>
                    ) }
                    { result.primary_text && <><h4>Primary Text</h4><p>{ result.primary_text }</p></> }
                    { result.intro_text && <><h4>Intro Text</h4><p>{ result.intro_text }</p></> }
                </div>
            ) }
        </div>
    );
}
