/**
 * Gutenberg Editor Sidebar – AI Assistant panel in block editor.
 * Registered via enqueue_block_editor_assets hook.
 */

import { registerPlugin }    from '@wordpress/plugins';
import { PluginSidebar }     from '@wordpress/edit-post';
import { useState, useEffect, useCallback } from '@wordpress/element';
import { useSelect, useDispatch } from '@wordpress/data';
import { Button, TextControl, SelectControl, Notice, Spinner, PanelBody, PanelRow, RangeControl } from '@wordpress/components';
import apiFetch from '@wordpress/api-fetch';

const { nonce, apiBase, postId, isPro } = window.aibawpEditor || {};

if ( nonce ) {
    apiFetch.use( apiFetch.createNonceMiddleware( nonce ) );
    apiFetch.use( apiFetch.createRootURLMiddleware( apiBase ) );
}

// ── SEO Score Panel ────────────────────────────────────────────────────────
function SeoScorePanel( { postId } ) {
    const [ analysis, setAnalysis ] = useState( null );
    const [ loading, setLoading ]   = useState( false );
    const [ keyword, setKeyword ]   = useState( '' );

    const analyze = async () => {
        setLoading( true );
        try {
            const res = await apiFetch( {
                path: 'seo/analyze',
                method: 'POST',
                data: { post_id: postId, keyword },
            } );
            setAnalysis( res.data );
        } catch ( e ) {
            console.error( e );
        } finally {
            setLoading( false );
        }
    };

    const scoreColor = ( s ) => s >= 80 ? '#059669' : s >= 60 ? '#D97706' : '#DC2626';

    return (
        <PanelBody title="🔍 SEO Score" initialOpen={ true }>
            <PanelRow>
                <TextControl
                    label="Focus Keyword"
                    value={ keyword }
                    onChange={ setKeyword }
                    placeholder="e.g. WordPress AI plugin"
                />
            </PanelRow>
            <PanelRow>
                <Button isPrimary onClick={ analyze } isBusy={ loading } disabled={ loading }>
                    { loading ? 'Analyzing…' : 'Run AI Analysis' }
                </Button>
            </PanelRow>

            { analysis && (
                <div style={ { marginTop: 12 } }>
                    <div style={ { textAlign: 'center', marginBottom: 12 } }>
                        <span style={ { fontSize: 36, fontWeight: 700, color: scoreColor( analysis.overall_score ) } }>
                            { analysis.overall_score }
                        </span>
                        <span style={ { color: '#64748B', fontSize: 18 } }>/100</span>
                    </div>

                    { [ [ 'Keyword', analysis.keyword_score ], [ 'Readability', analysis.readability_score ], [ 'Technical', analysis.technical_score ] ].map( ( [ label, score ] ) => (
                        <div key={ label } style={ { marginBottom: 6 } }>
                            <div style={ { display: 'flex', justifyContent: 'space-between', fontSize: 12, marginBottom: 2 } }>
                                <span>{ label }</span>
                                <span style={ { color: scoreColor( score ), fontWeight: 600 } }>{ score }</span>
                            </div>
                            <div style={ { height: 4, background: '#E2E8F0', borderRadius: 2 } }>
                                <div style={ { height: '100%', width: `${ score }%`, background: scoreColor( score ), borderRadius: 2, transition: 'width .5s' } } />
                            </div>
                        </div>
                    ) ) }

                    { ( analysis.issues || [] ).slice( 0, 3 ).map( ( issue, i ) => (
                        <Notice key={ i } status={ issue.type === 'error' ? 'error' : 'warning' } isDismissible={ false } style={ { marginTop: 6, fontSize: 12 } }>
                            { issue.message }
                        </Notice>
                    ) ) }
                </div>
            ) }
        </PanelBody>
    );
}

// ── Content Generate Panel ─────────────────────────────────────────────────
function ContentGeneratePanel( { postId } ) {
    const [ keyword, setKeyword ]   = useState( '' );
    const [ tone, setTone ]         = useState( 'professional' );
    const [ wordCount, setWordCount ] = useState( 800 );
    const [ loading, setLoading ]   = useState( false );
    const [ notice, setNotice ]     = useState( null );

    const postTitle = useSelect( ( select ) => select( 'core/editor' ).getEditedPostAttribute( 'title' ) );
    const { editPost } = useDispatch( 'core/editor' );

    const generate = async () => {
        setLoading( true );
        setNotice( null );
        try {
            const res = await apiFetch( {
                path: 'content/generate',
                method: 'POST',
                data: { type: 'blog', title: postTitle, keyword, tone, word_count: wordCount },
            } );
            // Insert generated content as post body.
            editPost( { content: res.data.content } );
            setNotice( { type: 'success', message: `✅ Generated ${res.data.word_count} words!` } );
        } catch ( e ) {
            setNotice( { type: 'error', message: e.message || 'Generation failed.' } );
        } finally {
            setLoading( false );
        }
    };

    return (
        <PanelBody title="✨ AI Content Generator" initialOpen={ false }>
            <PanelRow>
                <TextControl
                    label="Focus Keyword"
                    value={ keyword }
                    onChange={ setKeyword }
                    placeholder="Target keyword"
                />
            </PanelRow>
            <PanelRow>
                <SelectControl
                    label="Tone"
                    value={ tone }
                    onChange={ setTone }
                    options={ [
                        { value: 'professional', label: 'Professional' },
                        { value: 'casual',       label: 'Casual'       },
                        { value: 'friendly',     label: 'Friendly'     },
                        { value: 'authoritative', label: 'Authoritative' },
                    ] }
                />
            </PanelRow>
            <PanelRow>
                <RangeControl
                    label={ `Word Count: ~${wordCount}` }
                    value={ wordCount }
                    onChange={ setWordCount }
                    min={ 300 }
                    max={ 2500 }
                    step={ 100 }
                />
            </PanelRow>

            { notice && (
                <Notice status={ notice.type } isDismissible onRemove={ () => setNotice( null ) }>
                    { notice.message }
                </Notice>
            ) }

            <PanelRow>
                <Button isPrimary onClick={ generate } isBusy={ loading } disabled={ loading } style={ { width: '100%', justifyContent: 'center' } }>
                    { loading ? <><Spinner /> Generating…</> : '✨ Generate Post (12 credits)' }
                </Button>
            </PanelRow>
        </PanelBody>
    );
}

// ── Meta Generator Panel ───────────────────────────────────────────────────
function MetaPanel( { postId } ) {
    const [ loading, setLoading ] = useState( false );
    const [ meta, setMeta ]       = useState( null );

    const generateMeta = async () => {
        setLoading( true );
        try {
            const res = await apiFetch( {
                path: 'seo/meta/generate',
                method: 'POST',
                data: { post_id: postId },
            } );
            setMeta( res.data );
        } catch ( e ) {
            console.error( e );
        } finally {
            setLoading( false );
        }
    };

    return (
        <PanelBody title="📝 AI Meta Tags" initialOpen={ false }>
            <PanelRow>
                <Button isSecondary onClick={ generateMeta } isBusy={ loading } disabled={ loading } style={ { width: '100%', justifyContent: 'center' } }>
                    { loading ? 'Generating…' : 'Generate Meta (2 credits)' }
                </Button>
            </PanelRow>
            { meta && (
                <div style={ { marginTop: 12, fontSize: 12 } }>
                    <div style={ { marginBottom: 8 } }>
                        <strong>Title:</strong>
                        <p style={ { margin: '2px 0', padding: '6px 8px', background: '#F8FAFC', borderRadius: 4, border: '1px solid #E2E8F0' } }>
                            { meta.meta_title }
                            <span style={ { color: meta.meta_title?.length > 60 ? '#DC2626' : '#059669', marginLeft: 8, fontSize: 11 } }>
                                { meta.meta_title?.length || 0 }/60
                            </span>
                        </p>
                    </div>
                    <div>
                        <strong>Description:</strong>
                        <p style={ { margin: '2px 0', padding: '6px 8px', background: '#F8FAFC', borderRadius: 4, border: '1px solid #E2E8F0', lineHeight: 1.4 } }>
                            { meta.meta_description }
                            <span style={ { color: meta.meta_description?.length > 160 ? '#DC2626' : '#059669', marginLeft: 8, fontSize: 11 } }>
                                { meta.meta_description?.length || 0 }/160
                            </span>
                        </p>
                    </div>
                </div>
            ) }
        </PanelBody>
    );
}

// ── Internal Links Panel ───────────────────────────────────────────────────
function InternalLinksPanel( { postId } ) {
    const [ suggestions, setSuggestions ] = useState( [] );
    const [ loading, setLoading ]         = useState( false );

    const load = async () => {
        setLoading( true );
        try {
            const res = await apiFetch( { path: `content/links/${ postId }` } );
            setSuggestions( res.data || [] );
        } catch ( e ) {
            console.error( e );
        } finally {
            setLoading( false );
        }
    };

    return (
        <PanelBody title="🔗 Internal Links" initialOpen={ false }>
            <PanelRow>
                <Button isSecondary onClick={ load } isBusy={ loading } disabled={ loading } style={ { width: '100%', justifyContent: 'center' } }>
                    { loading ? 'Loading…' : 'Find Link Suggestions' }
                </Button>
            </PanelRow>
            { suggestions.length > 0 && (
                <div style={ { marginTop: 10 } }>
                    { suggestions.map( ( s, i ) => (
                        <div key={ i } style={ { display: 'flex', alignItems: 'center', justifyContent: 'space-between', padding: '6px 0', borderBottom: '1px solid #F1F5F9', fontSize: 12 } }>
                            <span>{ s.title }</span>
                            <a href={ s.url } target="_blank" rel="noreferrer" style={ { color: '#1A56DB', fontSize: 11 } }>View →</a>
                        </div>
                    ) ) }
                </div>
            ) }
            { ! loading && suggestions.length === 0 && (
                <p style={ { fontSize: 12, color: '#64748B', marginTop: 8 } }>Click above to find relevant internal links for this post.</p>
            ) }
        </PanelBody>
    );
}

// ── Register Sidebar Plugin ────────────────────────────────────────────────
registerPlugin( 'aibawp-sidebar', {
    icon: '⚡',
    render: () => (
        <PluginSidebar
            name="aibawp-sidebar"
            title="AI Business Automation"
            icon="⚡"
        >
            <div style={ { padding: '0 0 16px' } }>
                { postId && (
                    <>
                        <SeoScorePanel postId={ postId } />
                        <ContentGeneratePanel postId={ postId } />
                        <MetaPanel postId={ postId } />
                        <InternalLinksPanel postId={ postId } />
                    </>
                ) }
            </div>
        </PluginSidebar>
    ),
} );
