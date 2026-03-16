/**
 * Content AI Page – blog generator, rewriter, history.
 */

import React, { useState, useEffect } from 'react';
import apiFetch from '@wordpress/api-fetch';

function GenerateForm({ onGenerated, notify, license }) {
    const [ form, setForm ] = useState( {
        type: 'blog', title: '', keyword: '', tone: 'professional',
        audience: 'general readers', word_count: 800, async: false,
    } );
    const [ loading, setLoading ] = useState( false );

    const tones = [ 'professional', 'casual', 'friendly', 'authoritative', 'humorous', 'inspirational' ];

    const handleSubmit = async ( e ) => {
        e.preventDefault();
        if ( !form.title && !form.keyword ) {
            notify( 'Please enter a title or keyword.', 'error' );
            return;
        }
        setLoading( true );
        try {
            const res = await apiFetch( { path: 'content/generate', method: 'POST', data: form } );
            notify( 'Content generated successfully!' );
            onGenerated( res.data );
        } catch ( err ) {
            notify( err.message || 'Generation failed.', 'error' );
        } finally {
            setLoading( false );
        }
    };

    const update = ( k, v ) => setForm( f => ( { ...f, [ k ]: v } ) );

    return (
        <form onSubmit={ handleSubmit } className="aibawp-form">
            <div className="aibawp-form-row">
                <label className="aibawp-label">Content Type</label>
                <select className="aibawp-select" value={ form.type } onChange={ e => update( 'type', e.target.value ) }>
                    <option value="blog">Blog Post</option>
                    <option value="product">Product Description</option>
                    <option value="landing">Landing Page Copy</option>
                    <option value="email">Email Campaign</option>
                </select>
            </div>

            <div className="aibawp-form-row">
                <label className="aibawp-label">Title (or leave blank to auto-generate)</label>
                <input
                    className="aibawp-input"
                    type="text"
                    value={ form.title }
                    onChange={ e => update( 'title', e.target.value ) }
                    placeholder="e.g. 10 Best SEO Tips for 2026"
                />
            </div>

            <div className="aibawp-form-row">
                <label className="aibawp-label">Focus Keyword *</label>
                <input
                    className="aibawp-input"
                    type="text"
                    value={ form.keyword }
                    onChange={ e => update( 'keyword', e.target.value ) }
                    placeholder="e.g. SEO tips for small business"
                    required={ !form.title }
                />
            </div>

            <div className="aibawp-form-grid-2">
                <div className="aibawp-form-row">
                    <label className="aibawp-label">Tone</label>
                    <select className="aibawp-select" value={ form.tone } onChange={ e => update( 'tone', e.target.value ) }>
                        { tones.map( t => <option key={ t } value={ t }>{ t.charAt( 0 ).toUpperCase() + t.slice( 1 ) }</option> ) }
                    </select>
                </div>
                <div className="aibawp-form-row">
                    <label className="aibawp-label">Word Count</label>
                    <select className="aibawp-select" value={ form.word_count } onChange={ e => update( 'word_count', Number( e.target.value ) ) }>
                        { [ 300, 500, 800, 1200, 1800, 2500 ].map( n => <option key={ n } value={ n }>~{ n } words</option> ) }
                    </select>
                </div>
            </div>

            <div className="aibawp-form-row">
                <label className="aibawp-label">Target Audience</label>
                <input
                    className="aibawp-input"
                    type="text"
                    value={ form.audience }
                    onChange={ e => update( 'audience', e.target.value ) }
                    placeholder="e.g. small business owners, marketing managers"
                />
            </div>

            <div className="aibawp-form-footer">
                <div className="aibawp-credit-cost">
                    <span>⚡ ~12 credits</span>
                </div>
                <button
                    type="submit"
                    className="aibawp-btn aibawp-btn--primary"
                    disabled={ loading }
                >
                    { loading ? '✨ Generating…' : '✨ Generate with AI' }
                </button>
            </div>
        </form>
    );
}

function GeneratedContent({ content, onPublish, onDiscard }) {
    const [ publishing, setPublishing ] = useState( false );
    const [ status, setStatus ] = useState( 'draft' );

    const handlePublish = async () => {
        setPublishing( true );
        try {
            await onPublish( status );
        } finally {
            setPublishing( false );
        }
    };

    return (
        <div className="aibawp-generated-content">
            <div className="aibawp-generated-content__header">
                <h3>{ content.title || 'Generated Content' }</h3>
                <div className="aibawp-badge aibawp-badge--success">{ content.word_count } words</div>
            </div>

            { content.excerpt && (
                <div className="aibawp-generated-content__excerpt">
                    <strong>Excerpt:</strong> { content.excerpt }
                </div>
            ) }

            <div
                className="aibawp-generated-content__body"
                dangerouslySetInnerHTML={ { __html: content.content } }
            />

            { content.suggested_tags?.length > 0 && (
                <div className="aibawp-generated-content__tags">
                    <strong>Suggested tags:</strong>
                    { content.suggested_tags.map( t => (
                        <span key={ t } className="aibawp-tag">{ t }</span>
                    ) ) }
                </div>
            ) }

            <div className="aibawp-generated-content__footer">
                <div className="aibawp-form-row-inline">
                    <select className="aibawp-select" value={ status } onChange={ e => setStatus( e.target.value ) }>
                        <option value="draft">Save as Draft</option>
                        <option value="publish">Publish Now</option>
                        <option value="pending">Pending Review</option>
                    </select>
                    <button className="aibawp-btn aibawp-btn--primary" onClick={ handlePublish } disabled={ publishing }>
                        { publishing ? 'Publishing…' : 'Save to WordPress' }
                    </button>
                </div>
                <button className="aibawp-btn aibawp-btn--ghost" onClick={ onDiscard }>
                    Discard
                </button>
            </div>
        </div>
    );
}

function HistoryTable({ items, onView }) {
    if ( !items.length ) {
        return <p className="aibawp-empty">No generated content yet. Use the generator above to create your first piece!</p>;
    }

    return (
        <table className="aibawp-table">
            <thead>
                <tr>
                    <th>Title</th>
                    <th>Type</th>
                    <th>Words</th>
                    <th>Status</th>
                    <th>Created</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                { items.map( item => (
                    <tr key={ item.id }>
                        <td>{ item.title || '(untitled)' }</td>
                        <td><span className="aibawp-badge">{ item.content_type }</span></td>
                        <td>{ item.word_count }</td>
                        <td><span className={ `aibawp-badge aibawp-badge--${ item.status === 'published' ? 'success' : 'default' }` }>{ item.status }</span></td>
                        <td>{ new Date( item.created_at ).toLocaleDateString() }</td>
                        <td>
                            <button className="aibawp-btn aibawp-btn--xs aibawp-btn--ghost" onClick={ () => onView( item ) }>
                                View
                            </button>
                        </td>
                    </tr>
                ) ) }
            </tbody>
        </table>
    );
}

export default function ContentAI({ notify, license }) {
    const [ tab, setTab ]           = useState( 'generate' );
    const [ generated, setGenerated ] = useState( null );
    const [ history, setHistory ]   = useState( [] );
    const [ histLoading, setHistLoading ] = useState( false );
    const [ viewItem, setViewItem ] = useState( null );

    const loadHistory = () => {
        setHistLoading( true );
        apiFetch( { path: 'content/history?limit=20' } )
            .then( r => setHistory( r.data || [] ) )
            .finally( () => setHistLoading( false ) );
    };

    useEffect( () => {
        if ( tab === 'history' ) loadHistory();
    }, [ tab ] );

    const handleGenerated = ( data ) => {
        setGenerated( data );
        setTab( 'result' );
    };

    const handlePublish = async ( status ) => {
        try {
            const res = await apiFetch( {
                path: 'content/generate',
                method: 'POST',
                data: { type: 'blog', title: generated.title, keyword: '', word_count: 800 },
            } );
            notify( 'Saved to WordPress!' );
            setGenerated( null );
            setTab( 'history' );
        } catch ( err ) {
            notify( err.message || 'Failed to save.', 'error' );
        }
    };

    return (
        <div className="aibawp-page">
            <div className="aibawp-page__header">
                <div>
                    <h1 className="aibawp-page__title">Content AI</h1>
                    <p className="aibawp-page__subtitle">Generate blog posts, product descriptions, and more</p>
                </div>
            </div>

            <div className="aibawp-tabs">
                { [ 'generate', 'history', 'image' ].map( t => (
                    <button
                        key={ t }
                        className={ `aibawp-tab ${ tab === t || ( tab === 'result' && t === 'generate' ) ? 'aibawp-tab--active' : '' }` }
                        onClick={ () => { if ( t !== 'result' ) setTab( t ); } }
                    >
                        { { generate: '✨ Generate', history: '📋 History', image: '🖼️ Images' }[ t ] }
                    </button>
                ) ) }
            </div>

            <div className="aibawp-tab-content">
                { tab === 'generate' && (
                    <div className="aibawp-card">
                        <h2 className="aibawp-card__title">Generate New Content</h2>
                        <GenerateForm onGenerated={ handleGenerated } notify={ notify } license={ license } />
                    </div>
                ) }

                { tab === 'result' && generated && (
                    <GeneratedContent
                        content={ generated }
                        onPublish={ handlePublish }
                        onDiscard={ () => { setGenerated( null ); setTab( 'generate' ); } }
                    />
                ) }

                { tab === 'history' && (
                    <div className="aibawp-card">
                        <div className="aibawp-card__header">
                            <h2 className="aibawp-card__title">Generation History</h2>
                            <button className="aibawp-btn aibawp-btn--sm aibawp-btn--ghost" onClick={ loadHistory }>
                                ↻ Refresh
                            </button>
                        </div>
                        { histLoading ? <div className="aibawp-loading">Loading…</div> : <HistoryTable items={ history } onView={ setViewItem } /> }
                    </div>
                ) }

                { tab === 'image' && (
                    <ImageGenerator notify={ notify } license={ license } />
                ) }
            </div>
        </div>
    );
}

function ImageGenerator({ notify, license }) {
    const [ prompt, setPrompt ] = useState( '' );
    const [ postId, setPostId ] = useState( '' );
    const [ loading, setLoading ] = useState( false );
    const [ result, setResult ] = useState( null );

    const generate = async () => {
        if ( !prompt && !postId ) { notify( 'Enter a prompt or post ID.', 'error' ); return; }
        if ( !license.valid ) { notify( 'Image generation requires Pro.', 'error' ); return; }
        setLoading( true );
        try {
            const res = await apiFetch( {
                path: 'content/image/generate',
                method: 'POST',
                data: { prompt, post_id: Number( postId ) || 0, save_to_media: true },
            } );
            setResult( res.data );
            notify( 'Image generated and saved to media library!' );
        } catch ( err ) {
            notify( err.message || 'Image generation failed.', 'error' );
        } finally {
            setLoading( false );
        }
    };

    return (
        <div className="aibawp-card">
            <h2 className="aibawp-card__title">AI Image Generator</h2>
            { !license.valid && (
                <div className="aibawp-upgrade-prompt">
                    🔒 Image generation requires Pro. <a href="https://aibawp.com/pricing" target="_blank" rel="noreferrer">Upgrade →</a>
                </div>
            ) }
            <div className="aibawp-form">
                <div className="aibawp-form-row">
                    <label className="aibawp-label">Image Prompt</label>
                    <textarea
                        className="aibawp-textarea"
                        rows={ 3 }
                        value={ prompt }
                        onChange={ e => setPrompt( e.target.value ) }
                        placeholder="e.g. Professional hero image for a blog post about AI automation, modern tech aesthetic"
                    />
                </div>
                <div className="aibawp-form-row">
                    <label className="aibawp-label">Or generate from Post ID</label>
                    <input
                        className="aibawp-input"
                        type="number"
                        value={ postId }
                        onChange={ e => setPostId( e.target.value ) }
                        placeholder="WordPress post ID"
                    />
                </div>
                <button
                    className="aibawp-btn aibawp-btn--primary"
                    onClick={ generate }
                    disabled={ loading || !license.valid }
                >
                    { loading ? '🎨 Generating…' : '🎨 Generate Image (20 credits)' }
                </button>
            </div>
            { result?.url && (
                <div className="aibawp-image-result">
                    <img src={ result.url } alt="Generated" style={ { maxWidth: '100%', borderRadius: 8, marginTop: 16 } } />
                    { result.attachment_id && (
                        <p className="aibawp-small">
                            ✅ Saved to media library (ID: { result.attachment_id })
                        </p>
                    ) }
                </div>
            ) }
        </div>
    );
}
