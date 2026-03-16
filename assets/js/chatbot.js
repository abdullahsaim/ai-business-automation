/**
 * AIBAWP Chatbot Widget – vanilla JS, no framework dependencies.
 * Config is passed via wp_localize_script as window.aibawpChatbot
 */
( function () {
    'use strict';

    const cfg = window.aibawpChatbot || {};
    let sessionId   = sessionStorage.getItem( 'aibawp_sid' ) || generateId();
    let history     = [];
    let messageCount = 0;
    let leadCaptured = false;
    let isOpen       = false;
    let isTyping     = false;

    sessionStorage.setItem( 'aibawp_sid', sessionId );

    // ── DOM refs ──────────────────────────────────────────────────────────────
    const widget      = document.getElementById( 'aibawp-chatbot-widget' );
    const window_el   = document.getElementById( 'aibawp-chat-window' );
    const toggle      = document.getElementById( 'aibawp-chat-toggle' );
    const closeBtn    = document.getElementById( 'aibawp-chat-close' );
    const messages    = document.getElementById( 'aibawp-chat-messages' );
    const input       = document.getElementById( 'aibawp-chat-input' );
    const sendBtn     = document.getElementById( 'aibawp-chat-send' );
    const leadForm    = document.getElementById( 'aibawp-lead-form' );
    const leadName    = document.getElementById( 'aibawp-lead-name' );
    const leadEmail   = document.getElementById( 'aibawp-lead-email' );
    const leadSubmit  = document.getElementById( 'aibawp-lead-submit' );
    const leadSkip    = document.getElementById( 'aibawp-lead-skip' );
    const unreadBadge = document.getElementById( 'aibawp-unread-badge' );

    if ( ! widget ) return;

    // ── Events ────────────────────────────────────────────────────────────────
    toggle.addEventListener( 'click', toggleChat );
    closeBtn.addEventListener( 'click', () => setOpen( false ) );
    sendBtn.addEventListener( 'click', sendMessage );
    leadSubmit.addEventListener( 'click', submitLead );
    leadSkip.addEventListener( 'click', () => { leadForm.hidden = true; } );

    input.addEventListener( 'keydown', ( e ) => {
        if ( e.key === 'Enter' && ! e.shiftKey ) {
            e.preventDefault();
            sendMessage();
        }
    } );

    // Auto-resize textarea.
    input.addEventListener( 'input', () => {
        input.style.height = 'auto';
        input.style.height = Math.min( input.scrollHeight, 100 ) + 'px';
    } );

    // ── Core functions ────────────────────────────────────────────────────────
    function toggleChat() {
        setOpen( ! isOpen );
    }

    function setOpen( open ) {
        isOpen = open;
        window_el.hidden = ! open;
        toggle.setAttribute( 'aria-expanded', open );

        const iconChat  = toggle.querySelector( '.aibawp-chat-toggle__icon--chat' );
        const iconClose = toggle.querySelector( '.aibawp-chat-toggle__icon--close' );
        iconChat.hidden  = open;
        iconClose.hidden = ! open;

        if ( open ) {
            input.focus();
            unreadBadge.hidden = true;
            widget.classList.add( 'aibawp-chatbot-widget--open' );
        } else {
            widget.classList.remove( 'aibawp-chatbot-widget--open' );
        }
    }

    async function sendMessage() {
        const text = input.value.trim();
        if ( ! text || isTyping ) return;

        input.value = '';
        input.style.height = 'auto';
        appendMessage( text, 'user' );

        messageCount++;
        history.push( { role: 'user', content: text } );

        showTyping();

        try {
            const res = await fetch( cfg.apiUrl, {
                method:  'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce':   cfg.nonce,
                },
                body: JSON.stringify( {
                    message:    text,
                    session_id: sessionId,
                    history:    history.slice( -8 ), // Last 8 messages for context.
                } ),
            } );

            const data = await res.json();
            hideTyping();

            const reply = data.data?.response || data.response || 'Sorry, I could not process that.';
            appendMessage( reply, 'bot' );
            history.push( { role: 'assistant', content: reply } );

            // Show lead form if threshold reached.
            if ( data.data?.show_lead_form && ! leadCaptured && ! leadForm ) {
                leadForm.hidden = false;
            }

            // Show unread badge if chat is closed.
            if ( ! isOpen ) {
                unreadBadge.hidden = false;
            }

        } catch ( err ) {
            hideTyping();
            appendMessage( 'Sorry, something went wrong. Please try again.', 'bot' );
        }
    }

    async function submitLead() {
        const email = leadEmail.value.trim();
        const name  = leadName.value.trim();

        if ( ! email || ! /\S+@\S+\.\S+/.test( email ) ) {
            leadEmail.classList.add( 'aibawp-input--error' );
            return;
        }

        leadEmail.classList.remove( 'aibawp-input--error' );

        try {
            await fetch( cfg.apiUrl.replace( '/message', '/lead/capture' ), {
                method:  'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce':   cfg.nonce,
                },
                body: JSON.stringify( { email, name, session_id: sessionId } ),
            } );

            leadCaptured = true;
            leadForm.hidden = true;
            appendMessage( 'Thanks! A member of our team may follow up. How else can I help?', 'bot' );

        } catch {
            appendMessage( 'Could not save your details right now. Please try again.', 'bot' );
        }
    }

    function appendMessage( text, role ) {
        const el  = document.createElement( 'div' );
        el.className = `aibawp-chat-message aibawp-chat-message--${ role }`;

        const bubble = document.createElement( 'div' );
        bubble.className = 'aibawp-chat-bubble';
        bubble.textContent = text;

        el.appendChild( bubble );
        messages.appendChild( el );
        messages.scrollTop = messages.scrollHeight;
    }

    function showTyping() {
        isTyping = true;
        sendBtn.disabled = true;

        const el  = document.createElement( 'div' );
        el.id = 'aibawp-typing';
        el.className = 'aibawp-chat-message aibawp-chat-message--bot';
        el.innerHTML = '<div class="aibawp-chat-bubble aibawp-typing"><span></span><span></span><span></span></div>';
        messages.appendChild( el );
        messages.scrollTop = messages.scrollHeight;
    }

    function hideTyping() {
        isTyping = false;
        sendBtn.disabled = false;
        const el = document.getElementById( 'aibawp-typing' );
        if ( el ) el.remove();
    }

    function generateId() {
        return Math.random().toString( 36 ).slice( 2 ) + Date.now().toString( 36 );
    }

} )();
