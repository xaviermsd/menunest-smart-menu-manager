/**
 * MenuNest: state of a content search box (the plus button's "Search" mode).
 *
 *   idle --search--> loading --resolve--> results | empty
 *                       |  \--reject---> error
 *   any --search--> loading   (a new search replaces the old one)
 *   any --clear---> idle      (query too short, or form closed)
 *
 * Every search gets a number and only the newest one counts. An answer that
 * belongs to an older search is dropped as stale, and that check runs before
 * the move check, so a late answer is reported as stale, not as a bad move.
 *
 * No DOM or network code here, so it can be tested with `node --test`.
 *
 * @package MenuNest
 */

( function ( root, factory ) {
	'use strict';
	var api = factory();
	if ( 'object' === typeof module && module.exports ) {
		module.exports = api;
	} else {
		root.MenuNestLookup = api;
	}
}( this, function () {
	'use strict';

	var STATES = Object.freeze( [ 'idle', 'loading', 'results', 'empty', 'error' ] );

	// Which answers each state accepts. "search" and "clear" are allowed from every state.
	var MOVES = Object.freeze( {
		idle: Object.freeze( [ 'search', 'clear' ] ),
		loading: Object.freeze( [ 'search', 'clear', 'resolve', 'reject' ] ),
		results: Object.freeze( [ 'search', 'clear' ] ),
		empty: Object.freeze( [ 'search', 'clear' ] ),
		error: Object.freeze( [ 'search', 'clear' ] )
	} );

	function initial() {
		return { status: 'idle', requestId: 0, query: '', rows: [], message: '' };
	}

	/**
	 * Work out the next state.
	 *
	 * @param {Object} state Current state.
	 * @param {Object} event { type, query?, requestId?, rows?, message? }
	 * @return {{ ok: boolean, state: Object, stale?: boolean, reason?: string }}
	 */
	function transition( state, event ) {
		var type = event && event.type;

		if ( ( 'resolve' === type || 'reject' === type ) && event.requestId !== state.requestId ) {
			return { ok: false, stale: true, state: state, reason: 'This answer belongs to an older search.' };
		}
		if ( ! MOVES[ state.status ] || MOVES[ state.status ].indexOf( type ) === -1 ) {
			return { ok: false, state: state, reason: 'Cannot "' + type + '" while the search is ' + state.status + '.' };
		}

		switch ( type ) {
			case 'search':
				return { ok: true, state: { status: 'loading', requestId: state.requestId + 1, query: String( event.query || '' ), rows: [], message: '' } };
			case 'clear':
				// Bump the number too, so an answer still on its way is dropped.
				return { ok: true, state: { status: 'idle', requestId: state.requestId + 1, query: '', rows: [], message: '' } };
			case 'resolve':
				var rows = Array.isArray( event.rows ) ? event.rows : [];
				return { ok: true, state: { status: rows.length ? 'results' : 'empty', requestId: state.requestId, query: state.query, rows: rows, message: '' } };
			case 'reject':
				return { ok: true, state: { status: 'error', requestId: state.requestId, query: state.query, rows: [], message: String( event.message || '' ) } };
		}
		return { ok: false, state: state, reason: 'Unknown move.' };
	}

	return Object.freeze( { STATES: STATES, MOVES: MOVES, initial: initial, transition: transition } );
} ) );
