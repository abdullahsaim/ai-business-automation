/**
 * Dashboard Page – main KPI overview and quick actions.
 */

import React, { useState, useEffect } from 'react';
import apiFetch from '@wordpress/api-fetch';
import { LineChart, Line, XAxis, YAxis, CartesianGrid, Tooltip, ResponsiveContainer, BarChart, Bar } from 'recharts';

function StatCard({ label, value, change, icon, color = '#1A56DB' }) {
    const isPositive = change >= 0;
    return (
        <div className="aibawp-stat-card">
            <div className="aibawp-stat-card__icon" style={ { color } }>{ icon }</div>
            <div className="aibawp-stat-card__body">
                <div className="aibawp-stat-card__value">{ value }</div>
                <div className="aibawp-stat-card__label">{ label }</div>
                { change !== undefined && (
                    <div className={ `aibawp-stat-card__change aibawp-stat-card__change--${ isPositive ? 'up' : 'down' }` }>
                        { isPositive ? '↑' : '↓' } { Math.abs( change ) }%
                    </div>
                ) }
            </div>
        </div>
    );
}

function QuickActionCard({ title, description, icon, onClick, disabled, badge }) {
    return (
        <button
            className="aibawp-quick-action"
            onClick={ onClick }
            disabled={ disabled }
        >
            { badge && <span className="aibawp-badge aibawp-badge--pro">{ badge }</span> }
            <span className="aibawp-quick-action__icon">{ icon }</span>
            <strong>{ title }</strong>
            <p>{ description }</p>
        </button>
    );
}

function InsightCard({ insight }) {
    return (
        <div className="aibawp-insight-card">
            <div className="aibawp-insight-card__icon">💡</div>
            <p>{ insight }</p>
        </div>
    );
}

export default function Dashboard({ config, license, modules, notify, navigate }) {
    const [ data, setData ]         = useState( null );
    const [ insights, setInsights ] = useState( null );
    const [ loading, setLoading ]   = useState( true );
    const [ days, setDays ]         = useState( 30 );

    useEffect( () => {
        let cancelled = false;
        setLoading( true );

        apiFetch( { path: `analytics/dashboard?days=${ days }` } )
            .then( res => { if ( !cancelled ) { setData( res.data ); setLoading( false ); } } )
            .catch( () => { if ( !cancelled ) setLoading( false ); } );

        if ( license.valid ) {
            apiFetch( { path: `analytics/insights?days=${ days }` } )
                .then( res => { if ( !cancelled ) setInsights( res.data ); } )
                .catch( () => {} );
        }

        return () => { cancelled = true; };
    }, [ days, license.valid ] );

    const trafficData = data?.traffic_by_day || [];
    const aiUsage     = data?.ai_usage?.by_module || [];

    return (
        <div className="aibawp-page">
            <div className="aibawp-page__header">
                <div>
                    <h1 className="aibawp-page__title">Dashboard</h1>
                    <p className="aibawp-page__subtitle">Your AI-powered business overview</p>
                </div>
                <div className="aibawp-page__actions">
                    <select
                        className="aibawp-select"
                        value={ days }
                        onChange={ e => setDays( Number( e.target.value ) ) }
                    >
                        <option value={ 7 }>Last 7 days</option>
                        <option value={ 30 }>Last 30 days</option>
                        <option value={ 90 }>Last 90 days</option>
                    </select>
                </div>
            </div>

            { loading ? (
                <div className="aibawp-loading">Loading dashboard data…</div>
            ) : (
                <>
                    { /* KPI Stats */ }
                    <div className="aibawp-stats-grid">
                        <StatCard
                            label="Page Views"
                            value={ ( data?.page_views || 0 ).toLocaleString() }
                            icon="👁️"
                            color="#1A56DB"
                        />
                        <StatCard
                            label="Leads Captured"
                            value={ ( data?.leads || 0 ).toLocaleString() }
                            icon="🎯"
                            color="#059669"
                        />
                        <StatCard
                            label="Conversions"
                            value={ ( data?.conversions || 0 ).toLocaleString() }
                            icon="✅"
                            color="#7C3AED"
                        />
                        <StatCard
                            label="Revenue"
                            value={ `${ data?.revenue?.toFixed( 2 ) || '0.00' }` }
                            icon="💰"
                            color="#D97706"
                        />
                        <StatCard
                            label="AI Credits Used"
                            value={ ( data?.ai_usage?.totals?.total_credits || 0 ).toLocaleString() }
                            icon="⚡"
                            color="#06B6D4"
                        />
                        <StatCard
                            label="Credits Remaining"
                            value={ license.credits.toLocaleString() }
                            icon="🔋"
                            color={ license.credits < 100 ? '#DC2626' : '#059669' }
                        />
                    </div>

                    { /* Traffic chart */ }
                    { trafficData.length > 0 && (
                        <div className="aibawp-card">
                            <h2 className="aibawp-card__title">Traffic Overview</h2>
                            <ResponsiveContainer width="100%" height={ 220 }>
                                <LineChart data={ trafficData }>
                                    <CartesianGrid strokeDasharray="3 3" stroke="#E2E8F0" />
                                    <XAxis dataKey="date" tick={ { fontSize: 12 } } />
                                    <YAxis tick={ { fontSize: 12 } } />
                                    <Tooltip />
                                    <Line type="monotone" dataKey="views" stroke="#1A56DB" strokeWidth={ 2 } dot={ false } />
                                </LineChart>
                            </ResponsiveContainer>
                        </div>
                    ) }

                    <div className="aibawp-two-col">
                        { /* AI usage by module */ }
                        { aiUsage.length > 0 && (
                            <div className="aibawp-card">
                                <h2 className="aibawp-card__title">AI Usage by Module</h2>
                                <ResponsiveContainer width="100%" height={ 200 }>
                                    <BarChart data={ aiUsage }>
                                        <CartesianGrid strokeDasharray="3 3" stroke="#E2E8F0" />
                                        <XAxis dataKey="module" tick={ { fontSize: 11 } } />
                                        <YAxis tick={ { fontSize: 11 } } />
                                        <Tooltip />
                                        <Bar dataKey="credits" fill="#1A56DB" radius={ [ 4, 4, 0, 0 ] } />
                                    </BarChart>
                                </ResponsiveContainer>
                            </div>
                        ) }

                        { /* AI Insights */ }
                        <div className="aibawp-card">
                            <h2 className="aibawp-card__title">AI Insights</h2>
                            { ! license.valid ? (
                                <div className="aibawp-upgrade-prompt">
                                    <p>🔒 AI-generated business insights require a Pro plan.</p>
                                    <a href="https://aibawp.com/pricing" target="_blank" rel="noreferrer" className="aibawp-btn aibawp-btn--primary aibawp-btn--sm">
                                        Upgrade to Pro
                                    </a>
                                </div>
                            ) : insights ? (
                                <>
                                    <p className="aibawp-insight-summary">{ insights.summary }</p>
                                    { ( insights.recommendations || [] ).slice( 0, 3 ).map( ( r, i ) => (
                                        <InsightCard key={ i } insight={ r } />
                                    ) ) }
                                </>
                            ) : (
                                <div className="aibawp-loading">Generating insights…</div>
                            ) }
                        </div>
                    </div>

                    { /* Quick Actions */ }
                    <div className="aibawp-card">
                        <h2 className="aibawp-card__title">Quick Actions</h2>
                        <div className="aibawp-quick-actions-grid">
                            <QuickActionCard
                                title="Generate Blog Post"
                                description="Create SEO-optimized content with AI"
                                icon="✍️"
                                onClick={ () => navigate( 'content' ) }
                            />
                            <QuickActionCard
                                title="Analyze SEO"
                                description="Run AI SEO audit on your posts"
                                icon="🔍"
                                onClick={ () => navigate( 'seo' ) }
                            />
                            <QuickActionCard
                                title="Train Chatbot"
                                description="Rebuild knowledge base from content"
                                icon="🤖"
                                onClick={ () => {
                                    apiFetch( { path: 'chatbot/train', method: 'POST' } )
                                        .then( () => notify( 'Knowledge base rebuild queued!' ) )
                                        .catch( () => notify( 'Error queuing rebuild.', 'error' ) );
                                } }
                            />
                            { modules.woocommerceAi && (
                                <QuickActionCard
                                    title="Enhance Products"
                                    description="Generate AI product descriptions"
                                    icon="🛒"
                                    onClick={ () => navigate( 'woocommerce' ) }
                                />
                            ) }
                            <QuickActionCard
                                title="Create Workflow"
                                description="Automate repetitive marketing tasks"
                                icon="⚡"
                                onClick={ () => navigate( 'automation' ) }
                            />
                            <QuickActionCard
                                title="Sales Forecast"
                                description="AI-powered revenue predictions"
                                icon="📈"
                                onClick={ () => navigate( 'analytics' ) }
                                disabled={ !license.valid }
                                badge={ !license.valid ? 'PRO' : null }
                            />
                        </div>
                    </div>
                </>
            ) }
        </div>
    );
}
