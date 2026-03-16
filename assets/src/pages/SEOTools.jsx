/**
 * SEO Tools Page
 */
import React, { useState, useEffect } from 'react';
import apiFetch from '@wordpress/api-fetch';

export function SEOTools({ notify }) {
    const [ posts, setPosts ]       = useState( [] );
    const [ analyzing, setAnalyzing ] = useState( null );
    const [ result, setResult ]     = useState( null );
    const [ keyword, setKeyword ]   = useState( '' );
    const [ postId, setPostId ]     = useState( '' );

    useEffect( () => {
        apiFetch( { path: 'seo/overview?limit=20' } )
            .then( r => setPosts( r.data || [] ) )
            .catch( () => {} );
    }, [] );

    const analyze = async () => {
        if ( !postId ) { notify( 'Enter a post ID.', 'error' ); return; }
        setAnalyzing( postId );
        try {
            const res = await apiFetch( {
                path: 'seo/analyze',
                method: 'POST',
                data: { post_id: Number( postId ), keyword },
            } );
            setResult( res.data );
            notify( 'SEO analysis complete!' );
        } catch ( err ) {
            notify( err.message || 'Analysis failed.', 'error' );
        } finally {
            setAnalyzing( null );
        }
    };

    const generateMeta = async () => {
        if ( !postId ) { notify( 'Enter a post ID first.', 'error' ); return; }
        try {
            const res = await apiFetch( {
                path: 'seo/meta/generate',
                method: 'POST',
                data: { post_id: Number( postId ), keyword },
            } );
            notify( `Meta generated! Title: "${ res.data.meta_title }"` );
        } catch ( err ) {
            notify( err.message || 'Meta generation failed.', 'error' );
        }
    };

    const scoreColor = ( s ) => s >= 80 ? '#059669' : s >= 60 ? '#D97706' : '#DC2626';

    return (
        <div className="aibawp-page">
            <div className="aibawp-page__header">
                <h1 className="aibawp-page__title">SEO Tools</h1>
                <p className="aibawp-page__subtitle">AI-powered on-page SEO analysis and optimization</p>
            </div>

            <div className="aibawp-two-col">
                <div className="aibawp-card">
                    <h2 className="aibawp-card__title">Analyze Post</h2>
                    <div className="aibawp-form">
                        <div className="aibawp-form-row">
                            <label className="aibawp-label">Post ID</label>
                            <input className="aibawp-input" type="number" value={ postId } onChange={ e => setPostId( e.target.value ) } placeholder="WordPress post ID" />
                        </div>
                        <div className="aibawp-form-row">
                            <label className="aibawp-label">Focus Keyword</label>
                            <input className="aibawp-input" type="text" value={ keyword } onChange={ e => setKeyword( e.target.value ) } placeholder="e.g. WordPress SEO plugin" />
                        </div>
                        <div className="aibawp-form-actions">
                            <button className="aibawp-btn aibawp-btn--primary" onClick={ analyze } disabled={ !!analyzing }>
                                { analyzing ? '🔍 Analyzing…' : '🔍 Run SEO Analysis (8 credits)' }
                            </button>
                            <button className="aibawp-btn aibawp-btn--secondary" onClick={ generateMeta }>
                                📝 Generate Meta (2 credits)
                            </button>
                        </div>
                    </div>

                    { result && (
                        <div className="aibawp-seo-result">
                            <div className="aibawp-seo-score" style={ { color: scoreColor( result.overall_score ) } }>
                                <span className="aibawp-seo-score__number">{ result.overall_score }</span>
                                <span className="aibawp-seo-score__label">/ 100</span>
                            </div>
                            <div className="aibawp-seo-breakdown">
                                { [ [ 'Keyword', result.keyword_score ], [ 'Readability', result.readability_score ], [ 'Technical', result.technical_score ], [ 'Links', result.link_score ] ].map( ( [ label, score ] ) => (
                                    <div key={ label } className="aibawp-seo-breakdown__item">
                                        <span>{ label }</span>
                                        <div className="aibawp-progress">
                                            <div className="aibawp-progress__fill" style={ { width: `${ score }%`, background: scoreColor( score ) } } />
                                        </div>
                                        <span style={ { color: scoreColor( score ) } }>{ score }</span>
                                    </div>
                                ) ) }
                            </div>
                            <div className="aibawp-seo-issues">
                                <h4>Issues & Suggestions</h4>
                                { ( result.issues || [] ).map( ( issue, i ) => (
                                    <div key={ i } className={ `aibawp-issue aibawp-issue--${ issue.type }` }>
                                        <span className="aibawp-issue__icon">{ issue.type === 'error' ? '❌' : issue.type === 'warning' ? '⚠️' : '💡' }</span>
                                        <span>{ issue.message }</span>
                                    </div>
                                ) ) }
                            </div>
                        </div>
                    ) }
                </div>

                <div className="aibawp-card">
                    <h2 className="aibawp-card__title">SEO Overview</h2>
                    { posts.length === 0 ? (
                        <p className="aibawp-empty">No analyzed posts yet. Run your first analysis above.</p>
                    ) : (
                        <table className="aibawp-table aibawp-table--compact">
                            <thead><tr><th>Post</th><th>Keyword</th><th>Score</th></tr></thead>
                            <tbody>
                                { posts.map( p => (
                                    <tr key={ p.post_id }>
                                        <td><a href={ `post.php?post=${ p.post_id }&action=edit` } target="_blank" rel="noreferrer">{ p.post_title }</a></td>
                                        <td>{ p.focus_keyword || '—' }</td>
                                        <td><span className="aibawp-score-badge" style={ { background: scoreColor( p.overall_score ) } }>{ p.overall_score }</span></td>
                                    </tr>
                                ) ) }
                            </tbody>
                        </table>
                    ) }
                </div>
            </div>
        </div>
    );
}
export default SEOTools;


/**
 * Chatbot Page
 */
export function Chatbot({ notify }) {
    const [ tab, setTab ] = useState( 'inbox' );
    const [ conversations, setConversations ] = useState( [] );
    const [ leads, setLeads ]       = useState( [] );
    const [ kbStats, setKbStats ]   = useState( null );
    const [ retraining, setRetraining ] = useState( false );

    useEffect( () => {
        apiFetch( { path: 'chatbot/conversations?limit=20' } ).then( r => setConversations( r.data || [] ) ).catch( () => {} );
        apiFetch( { path: 'chatbot/leads?limit=20' } ).then( r => setLeads( r.data || [] ) ).catch( () => {} );
        apiFetch( { path: 'chatbot/knowledge/stats' } ).then( r => setKbStats( r.data ) ).catch( () => {} );
    }, [] );

    const retrain = async () => {
        setRetraining( true );
        try {
            await apiFetch( { path: 'chatbot/train', method: 'POST' } );
            notify( 'Knowledge base rebuild queued! This may take a few minutes.' );
        } catch { notify( 'Retrain failed.', 'error' ); }
        finally { setRetraining( false ); }
    };

    return (
        <div className="aibawp-page">
            <div className="aibawp-page__header">
                <h1 className="aibawp-page__title">AI Chatbot</h1>
                <p className="aibawp-page__subtitle">RAG-powered customer support chatbot</p>
            </div>

            { kbStats && (
                <div className="aibawp-stats-row">
                    <div className="aibawp-stat-pill">📚 { kbStats.chunks } knowledge chunks</div>
                    <div className="aibawp-stat-pill">📄 { kbStats.posts } indexed pages</div>
                    <div className="aibawp-stat-pill">🕐 Rebuilt: { kbStats.last_rebuilt }</div>
                    <button className="aibawp-btn aibawp-btn--sm aibawp-btn--secondary" onClick={ retrain } disabled={ retraining }>
                        { retraining ? '⏳ Queuing…' : '🔄 Rebuild Knowledge Base' }
                    </button>
                </div>
            ) }

            <div className="aibawp-tabs">
                { [ [ 'inbox', '💬 Conversations' ], [ 'leads', '🎯 Leads' ], [ 'preview', '👁️ Preview' ] ].map( ( [ id, label ] ) => (
                    <button key={ id } className={ `aibawp-tab ${ tab === id ? 'aibawp-tab--active' : '' }` } onClick={ () => setTab( id ) }>{ label }</button>
                ) ) }
            </div>

            { tab === 'inbox' && (
                <div className="aibawp-card">
                    <h2 className="aibawp-card__title">Conversation Inbox</h2>
                    { conversations.length === 0 ? (
                        <p className="aibawp-empty">No conversations yet. The chatbot widget is shown to all visitors.</p>
                    ) : (
                        <table className="aibawp-table">
                            <thead><tr><th>Session</th><th>Messages</th><th>Status</th><th>Started</th></tr></thead>
                            <tbody>
                                { conversations.map( c => (
                                    <tr key={ c.id }>
                                        <td><code>{ c.session_id.slice( 0, 12 ) }…</code></td>
                                        <td>{ c.message_count }</td>
                                        <td><span className={ `aibawp-badge aibawp-badge--${ c.status === 'active' ? 'success' : c.status === 'escalated' ? 'warning' : 'default' }` }>{ c.status }</span></td>
                                        <td>{ new Date( c.created_at ).toLocaleString() }</td>
                                    </tr>
                                ) ) }
                            </tbody>
                        </table>
                    ) }
                </div>
            ) }

            { tab === 'leads' && (
                <div className="aibawp-card">
                    <h2 className="aibawp-card__title">Captured Leads</h2>
                    { leads.length === 0 ? (
                        <p className="aibawp-empty">No leads yet. Leads are captured when visitors submit the chatbot lead form.</p>
                    ) : (
                        <table className="aibawp-table">
                            <thead><tr><th>Email</th><th>Name</th><th>Stage</th><th>Score</th><th>Source</th></tr></thead>
                            <tbody>
                                { leads.map( l => (
                                    <tr key={ l.id }>
                                        <td>{ l.email }</td>
                                        <td>{ l.name || '—' }</td>
                                        <td><span className={ `aibawp-badge aibawp-badge--${ l.stage === 'hot' ? 'danger' : l.stage === 'warm' ? 'warning' : 'default' }` }>{ l.stage }</span></td>
                                        <td><strong>{ l.score }</strong></td>
                                        <td>{ l.source }</td>
                                    </tr>
                                ) ) }
                            </tbody>
                        </table>
                    ) }
                </div>
            ) }

            { tab === 'preview' && (
                <div className="aibawp-card">
                    <h2 className="aibawp-card__title">Chatbot Preview</h2>
                    <p className="aibawp-text-muted">The chatbot widget appears in the bottom corner of your site. Test it live on your frontend.</p>
                    <a href={ window.aibawpConfig?.siteUrl || '/' } target="_blank" rel="noreferrer" className="aibawp-btn aibawp-btn--secondary">
                        Open Frontend →
                    </a>
                </div>
            ) }
        </div>
    );
}


/**
 * Automations Page – workflow builder and management.
 */
export function Automations({ notify }) {
    const [ workflows, setWorkflows ] = useState( [] );
    const [ triggers, setTriggers ]   = useState( {} );
    const [ creating, setCreating ]   = useState( false );

    useEffect( () => {
        apiFetch( { path: 'workflows' } ).then( r => setWorkflows( r.data || [] ) ).catch( () => {} );
        apiFetch( { path: 'workflows/triggers' } ).then( r => setTriggers( r.data || {} ) ).catch( () => {} );
    }, [] );

    const toggleStatus = async ( wf ) => {
        const newStatus = wf.status === 'active' ? 'paused' : 'active';
        try {
            await apiFetch( { path: `workflows/${ wf.id }`, method: 'PUT', data: { status: newStatus } } );
            setWorkflows( prev => prev.map( w => w.id === wf.id ? { ...w, status: newStatus } : w ) );
            notify( `Workflow ${ newStatus === 'active' ? 'activated' : 'paused' }.` );
        } catch ( err ) {
            notify( err.message || 'Update failed.', 'error' );
        }
    };

    const deleteWorkflow = async ( id ) => {
        if ( !confirm( 'Delete this workflow?' ) ) return;
        try {
            await apiFetch( { path: `workflows/${ id }`, method: 'DELETE' } );
            setWorkflows( prev => prev.filter( w => w.id !== id ) );
            notify( 'Workflow deleted.' );
        } catch ( err ) {
            notify( err.message || 'Delete failed.', 'error' );
        }
    };

    return (
        <div className="aibawp-page">
            <div className="aibawp-page__header">
                <div>
                    <h1 className="aibawp-page__title">Automations</h1>
                    <p className="aibawp-page__subtitle">Visual workflow builder – automate your business operations</p>
                </div>
                <button className="aibawp-btn aibawp-btn--primary" onClick={ () => setCreating( true ) }>
                    + New Workflow
                </button>
            </div>

            <div className="aibawp-callout aibawp-callout--info">
                💡 <strong>Tip:</strong> Workflows execute automatically when their trigger fires. Use the Test button to run a workflow manually with sample data.
            </div>

            { workflows.length === 0 ? (
                <div className="aibawp-empty-state">
                    <div className="aibawp-empty-state__icon">⚡</div>
                    <h3>No workflows yet</h3>
                    <p>Create your first automation to start saving time. Popular workflows:</p>
                    <div className="aibawp-workflow-templates">
                        { [
                            { trigger: 'Post Published → Generate Social Posts', icon: '📢' },
                            { trigger: 'New Order → Send WhatsApp Notification', icon: '📱' },
                            { trigger: 'Abandoned Cart → Send Recovery Email', icon: '🛒' },
                            { trigger: 'New Lead → Add to Email Sequence', icon: '📧' },
                        ].map( ( t, i ) => (
                            <div key={ i } className="aibawp-workflow-template">
                                <span>{ t.icon }</span> { t.trigger }
                            </div>
                        ) ) }
                    </div>
                    <button className="aibawp-btn aibawp-btn--primary" onClick={ () => setCreating( true ) }>
                        Create First Workflow
                    </button>
                </div>
            ) : (
                <div className="aibawp-workflows-list">
                    { workflows.map( wf => (
                        <div key={ wf.id } className="aibawp-workflow-card">
                            <div className="aibawp-workflow-card__header">
                                <div>
                                    <h3>{ wf.name }</h3>
                                    <span className="aibawp-text-muted">Trigger: { triggers[ wf.trigger_type ]?.label || wf.trigger_type }</span>
                                </div>
                                <div className="aibawp-workflow-card__actions">
                                    <button
                                        className={ `aibawp-toggle ${ wf.status === 'active' ? 'aibawp-toggle--on' : '' }` }
                                        onClick={ () => toggleStatus( wf ) }
                                        title={ wf.status === 'active' ? 'Pause workflow' : 'Activate workflow' }
                                    >
                                        { wf.status === 'active' ? '🟢' : '⏸️' }
                                    </button>
                                    <button className="aibawp-btn aibawp-btn--xs aibawp-btn--ghost" onClick={ () => deleteWorkflow( wf.id ) }>🗑️</button>
                                </div>
                            </div>
                            <div className="aibawp-workflow-card__stats">
                                <span>✅ { wf.success_count } runs</span>
                                <span>❌ { wf.fail_count } failures</span>
                                <span>Last: { wf.last_run_at ? new Date( wf.last_run_at ).toLocaleString() : 'Never' }</span>
                            </div>
                        </div>
                    ) ) }
                </div>
            ) }

            { creating && <WorkflowCreator onClose={ () => setCreating( false ) } onCreated={ ( wf ) => { setWorkflows( p => [ ...p, wf ] ); setCreating( false ); notify( 'Workflow created!' ); } } notify={ notify } triggers={ triggers } /> }
        </div>
    );
}

function WorkflowCreator({ onClose, onCreated, notify, triggers }) {
    const [ name, setName ]           = useState( '' );
    const [ triggerType, setTrigger ] = useState( '' );
    const [ saving, setSaving ]       = useState( false );

    const save = async () => {
        if ( !name || !triggerType ) { notify( 'Name and trigger are required.', 'error' ); return; }
        setSaving( true );
        try {
            const res = await apiFetch( {
                path: 'workflows',
                method: 'POST',
                data: {
                    name,
                    trigger_type: triggerType,
                    workflow_json: JSON.stringify( { nodes: [], edges: [] } ),
                },
            } );
            onCreated( { id: res.data.id, name, trigger_type: triggerType, status: 'draft', success_count: 0, fail_count: 0, last_run_at: null } );
        } catch ( err ) {
            notify( err.message || 'Failed to create.', 'error' );
        } finally {
            setSaving( false );
        }
    };

    return (
        <div className="aibawp-modal-overlay">
            <div className="aibawp-modal">
                <div className="aibawp-modal__header">
                    <h2>New Workflow</h2>
                    <button className="aibawp-modal__close" onClick={ onClose }>✕</button>
                </div>
                <div className="aibawp-form">
                    <div className="aibawp-form-row">
                        <label className="aibawp-label">Workflow Name</label>
                        <input className="aibawp-input" value={ name } onChange={ e => setName( e.target.value ) } placeholder="e.g. Post Published → Social Media" />
                    </div>
                    <div className="aibawp-form-row">
                        <label className="aibawp-label">Trigger</label>
                        <select className="aibawp-select" value={ triggerType } onChange={ e => setTrigger( e.target.value ) }>
                            <option value="">— Select a trigger —</option>
                            { Object.entries( triggers ).map( ( [ slug, t ] ) => (
                                <option key={ slug } value={ slug }>{ t.label }</option>
                            ) ) }
                        </select>
                    </div>
                </div>
                <div className="aibawp-modal__footer">
                    <button className="aibawp-btn aibawp-btn--ghost" onClick={ onClose }>Cancel</button>
                    <button className="aibawp-btn aibawp-btn--primary" onClick={ save } disabled={ saving }>
                        { saving ? 'Creating…' : 'Create Workflow' }
                    </button>
                </div>
            </div>
        </div>
    );
}
export { Automations as default };


/**
 * Settings Page
 */
export function Settings({ notify }) {
    const [ settings, setSettings ] = useState( {} );
    const [ license, setLicense ]   = useState( {} );
    const [ apiKeys, setApiKeys ]   = useState( { openai: '', anthropic: '', local: '' } );
    const [ testing, setTesting ]   = useState( {} );
    const [ saving, setSaving ]     = useState( false );
    const [ licenseKey, setLicenseKey ] = useState( '' );
    const [ activating, setActivating ] = useState( false );

    useEffect( () => {
        apiFetch( { path: 'settings' } ).then( r => setSettings( r.data || {} ) ).catch( () => {} );
        apiFetch( { path: 'license' } ).then( r => setLicense( r.data || {} ) ).catch( () => {} );
    }, [] );

    const save = async () => {
        setSaving( true );
        try {
            await apiFetch( { path: 'settings', method: 'PUT', data: settings } );
            notify( 'Settings saved!' );
        } catch ( err ) {
            notify( err.message || 'Save failed.', 'error' );
        } finally {
            setSaving( false );
        }
    };

    const testKey = async ( provider ) => {
        const key = apiKeys[ provider ];
        if ( !key ) { notify( 'Enter an API key first.', 'error' ); return; }
        setTesting( t => ( { ...t, [ provider ]: true } ) );
        try {
            const res = await apiFetch( { path: 'settings/api-keys/test', method: 'POST', data: { provider, api_key: key } } );
            notify( res.data.valid ? `✅ ${ provider } API key is valid!` : `❌ ${ provider } API key is invalid.`, res.data.valid ? 'success' : 'error' );
        } catch ( err ) {
            notify( 'Test failed.', 'error' );
        } finally {
            setTesting( t => ( { ...t, [ provider ]: false } ) );
        }
    };

    const saveKey = async ( provider ) => {
        const key = apiKeys[ provider ];
        if ( !key ) return;
        try {
            await apiFetch( { path: 'settings/api-keys', method: 'POST', data: { provider, api_key: key } } );
            setApiKeys( k => ( { ...k, [ provider ]: '' } ) );
            notify( `${ provider } API key saved!` );
        } catch ( err ) {
            notify( 'Save failed.', 'error' );
        }
    };

    const activateLicense = async () => {
        if ( !licenseKey ) return;
        setActivating( true );
        try {
            const res = await apiFetch( { path: 'license/activate', method: 'POST', data: { license_key: licenseKey } } );
            setLicense( res.data );
            notify( res.data.valid ? '✅ License activated!' : '❌ Invalid license key.', res.data.valid ? 'success' : 'error' );
        } catch ( err ) {
            notify( 'Activation failed.', 'error' );
        } finally {
            setActivating( false );
        }
    };

    const upd = ( k, v ) => setSettings( s => ( { ...s, [ k ]: v } ) );

    return (
        <div className="aibawp-page">
            <div className="aibawp-page__header">
                <h1 className="aibawp-page__title">Settings</h1>
                <p className="aibawp-page__subtitle">Configure AI providers, modules, and integrations</p>
            </div>

            { /* License */ }
            <div className="aibawp-card">
                <h2 className="aibawp-card__title">License & Credits</h2>
                <div className="aibawp-license-status">
                    <div className={ `aibawp-license-badge aibawp-license-badge--${ license.tier || 'free' }` }>
                        { ( license.tier || 'free' ).toUpperCase() }
                    </div>
                    <div>
                        <strong>{ license.credits_remaining?.toLocaleString() || 0 }</strong> / { license.credits_total?.toLocaleString() || 500 } credits remaining
                    </div>
                    { !license.valid && <a href="https://aibawp.com/pricing" target="_blank" rel="noreferrer" className="aibawp-btn aibawp-btn--primary aibawp-btn--sm">Upgrade to Pro</a> }
                </div>
                { !license.valid && (
                    <div className="aibawp-form-row-inline" style={ { marginTop: 16 } }>
                        <input className="aibawp-input" value={ licenseKey } onChange={ e => setLicenseKey( e.target.value ) } placeholder="AIBAWP-XXXX-XXXX-XXXX" />
                        <button className="aibawp-btn aibawp-btn--secondary" onClick={ activateLicense } disabled={ activating }>
                            { activating ? 'Activating…' : 'Activate License' }
                        </button>
                    </div>
                ) }
            </div>

            { /* AI Provider */ }
            <div className="aibawp-card">
                <h2 className="aibawp-card__title">AI Provider</h2>
                <div className="aibawp-form-row">
                    <label className="aibawp-label">Provider</label>
                    <select className="aibawp-select" value={ settings.ai_provider || 'openai' } onChange={ e => upd( 'ai_provider', e.target.value ) }>
                        <option value="openai">OpenAI (GPT-4o)</option>
                        <option value="anthropic">Anthropic (Claude)</option>
                        <option value="local">Local LLM (Ollama)</option>
                    </select>
                </div>
                <div className="aibawp-form-row">
                    <label className="aibawp-label">Model</label>
                    <input className="aibawp-input" value={ settings.ai_model || '' } onChange={ e => upd( 'ai_model', e.target.value ) } placeholder="gpt-4o-mini" />
                </div>

                { [ 'openai', 'anthropic' ].map( provider => (
                    <div key={ provider } className="aibawp-api-key-row">
                        <label className="aibawp-label">{ provider === 'openai' ? 'OpenAI API Key' : 'Anthropic API Key' }</label>
                        <div className="aibawp-form-row-inline">
                            { settings[ `api_key_${ provider }_masked` ] && !apiKeys[ provider ] ? (
                                <span className="aibawp-input aibawp-input--readonly">{ settings[ `api_key_${ provider }_masked` ] }</span>
                            ) : (
                                <input
                                    className="aibawp-input"
                                    type="password"
                                    value={ apiKeys[ provider ] }
                                    onChange={ e => setApiKeys( k => ( { ...k, [ provider ]: e.target.value } ) ) }
                                    placeholder={ `Enter ${ provider } API key` }
                                />
                            ) }
                            <button className="aibawp-btn aibawp-btn--sm aibawp-btn--ghost" onClick={ () => testKey( provider ) } disabled={ testing[ provider ] }>
                                { testing[ provider ] ? '…' : 'Test' }
                            </button>
                            { apiKeys[ provider ] && (
                                <button className="aibawp-btn aibawp-btn--sm aibawp-btn--secondary" onClick={ () => saveKey( provider ) }>Save</button>
                            ) }
                        </div>
                    </div>
                ) ) }

                { settings.ai_provider === 'local' && (
                    <div className="aibawp-form-row">
                        <label className="aibawp-label">Local LLM URL</label>
                        <input className="aibawp-input" value={ settings.local_llm_url || 'http://localhost:11434/v1' } onChange={ e => upd( 'local_llm_url', e.target.value ) } />
                    </div>
                ) }
            </div>

            { /* Modules */ }
            <div className="aibawp-card">
                <h2 className="aibawp-card__title">Modules</h2>
                <div className="aibawp-modules-grid">
                    { [
                        [ 'module_content_ai_enabled', 'Content AI', '✍️' ],
                        [ 'module_seo_enabled', 'SEO Tools', '🔍' ],
                        [ 'module_chatbot_enabled', 'AI Chatbot', '🤖' ],
                        [ 'module_woocommerce_ai_enabled', 'WooCommerce AI', '🛒' ],
                        [ 'module_automation_enabled', 'Automations', '⚡' ],
                        [ 'module_marketing_enabled', 'Marketing', '📢' ],
                        [ 'module_analytics_enabled', 'Analytics', '📊' ],
                    ].map( ( [ key, label, icon ] ) => (
                        <label key={ key } className={ `aibawp-module-toggle ${ settings[ key ] ? 'aibawp-module-toggle--on' : '' }` }>
                            <span>{ icon } { label }</span>
                            <input type="checkbox" checked={ !!settings[ key ] } onChange={ e => upd( key, e.target.checked ) } style={ { display: 'none' } } />
                            <div className="aibawp-switch">
                                <div className="aibawp-switch__thumb" />
                            </div>
                        </label>
                    ) ) }
                </div>
            </div>

            { /* Chatbot */ }
            <div className="aibawp-card">
                <h2 className="aibawp-card__title">Chatbot Settings</h2>
                <div className="aibawp-form-grid-2">
                    <div className="aibawp-form-row">
                        <label className="aibawp-label">Welcome Message</label>
                        <input className="aibawp-input" value={ settings.chatbot_welcome_message || '' } onChange={ e => upd( 'chatbot_welcome_message', e.target.value ) } />
                    </div>
                    <div className="aibawp-form-row">
                        <label className="aibawp-label">Widget Position</label>
                        <select className="aibawp-select" value={ settings.chatbot_widget_position || 'bottom-right' } onChange={ e => upd( 'chatbot_widget_position', e.target.value ) }>
                            <option value="bottom-right">Bottom Right</option>
                            <option value="bottom-left">Bottom Left</option>
                        </select>
                    </div>
                    <div className="aibawp-form-row">
                        <label className="aibawp-label">Primary Color</label>
                        <input className="aibawp-input" type="color" value={ settings.chatbot_primary_color || '#1A56DB' } onChange={ e => upd( 'chatbot_primary_color', e.target.value ) } style={ { height: 40 } } />
                    </div>
                    <div className="aibawp-form-row">
                        <label className="aibawp-label">Show Lead Form After (messages)</label>
                        <input className="aibawp-input" type="number" value={ settings.chatbot_lead_form_after || 3 } onChange={ e => upd( 'chatbot_lead_form_after', Number( e.target.value ) ) } min="1" max="20" />
                    </div>
                </div>
            </div>

            <div className="aibawp-page__save-bar">
                <button className="aibawp-btn aibawp-btn--primary aibawp-btn--lg" onClick={ save } disabled={ saving }>
                    { saving ? 'Saving…' : '💾 Save All Settings' }
                </button>
            </div>
        </div>
    );
}
export { Settings as SettingsPage };
