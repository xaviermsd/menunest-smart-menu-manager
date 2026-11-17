/**
 * Tests for assets/js/lookup-state.js. Run with: node --test tests/js/*.test.js
 *
 * @package MenuNest
 */

'use strict';

const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const Lookup = require( '../../assets/js/lookup-state.js' );

function run( events ) {
	let state = Lookup.initial();
	for ( const event of events ) {
		const result = Lookup.transition( state, event );
		assert.ok( result.ok, result.reason );
		state = result.state;
	}
	return state;
}

test( 'starts idle with nothing found', () => {
	assert.deepEqual( Lookup.initial(), { status: 'idle', requestId: 0, query: '', rows: [], message: '' } );
	assert.notEqual( Lookup.initial(), Lookup.initial(), 'a fresh object every time' );
} );

test( 'every state has a move list', () => {
	assert.deepEqual( Object.keys( Lookup.MOVES ).sort(), [ ...Lookup.STATES ].sort() );
} );

test( 'search then results', () => {
	const state = run( [
		{ type: 'search', query: 'blue' },
		{ type: 'resolve', requestId: 1, rows: [ { title: 'Blue Tang' } ] },
	] );
	assert.equal( state.status, 'results' );
	assert.equal( state.query, 'blue' );
	assert.deepEqual( state.rows, [ { title: 'Blue Tang' } ] );
} );

test( 'search then nothing found', () => {
	const state = run( [ { type: 'search', query: 'zzz' }, { type: 'resolve', requestId: 1, rows: [] } ] );
	assert.equal( state.status, 'empty' );
} );

test( 'a broken answer counts as nothing found', () => {
	const state = run( [ { type: 'search', query: 'zzz' }, { type: 'resolve', requestId: 1, rows: null } ] );
	assert.equal( state.status, 'empty' );
	assert.deepEqual( state.rows, [] );
} );

test( 'search then error keeps the message', () => {
	const state = run( [ { type: 'search', query: 'blue' }, { type: 'reject', requestId: 1, message: 'Not allowed' } ] );
	assert.equal( state.status, 'error' );
	assert.equal( state.message, 'Not allowed' );
} );

test( 'a new search is allowed from every state', () => {
	for ( const status of Lookup.STATES ) {
		const result = Lookup.transition( { status, requestId: 5, query: 'x', rows: [], message: '' }, { type: 'search', query: 'y' } );
		assert.ok( result.ok, status );
		assert.equal( result.state.status, 'loading' );
		assert.equal( result.state.requestId, 6 );
	}
} );

test( 'clear is allowed from every state and empties the box', () => {
	for ( const status of Lookup.STATES ) {
		const result = Lookup.transition( { status, requestId: 5, query: 'x', rows: [ {} ], message: 'm' }, { type: 'clear' } );
		assert.ok( result.ok, status );
		assert.deepEqual( result.state, { status: 'idle', requestId: 6, query: '', rows: [], message: '' } );
	}
} );

test( 'answers are refused when nothing is loading', () => {
	for ( const status of [ 'idle', 'results', 'empty', 'error' ] ) {
		const state = { status, requestId: 3, query: 'x', rows: [], message: '' };
		for ( const type of [ 'resolve', 'reject' ] ) {
			const result = Lookup.transition( state, { type, requestId: 3, rows: [] } );
			assert.equal( result.ok, false, status + ' ' + type );
			assert.equal( result.stale, undefined );
			assert.equal( result.state, state, 'state left as it was' );
		}
	}
} );

test( 'the newest search wins: an older answer is dropped as stale', () => {
	let state = run( [ { type: 'search', query: 'bl' }, { type: 'search', query: 'blue' } ] );
	const late = Lookup.transition( state, { type: 'resolve', requestId: 1, rows: [ { title: 'Black Sand' } ] } );
	assert.equal( late.ok, false );
	assert.equal( late.stale, true );
	assert.equal( late.state.status, 'loading' );

	state = Lookup.transition( state, { type: 'resolve', requestId: 2, rows: [ { title: 'Blue Tang' } ] } ).state;
	assert.equal( state.status, 'results' );
	assert.equal( state.rows[ 0 ].title, 'Blue Tang' );
} );

test( 'a late answer after results is reported as stale, not as a bad move', () => {
	const state = run( [
		{ type: 'search', query: 'bl' },
		{ type: 'search', query: 'blue' },
		{ type: 'resolve', requestId: 2, rows: [ { title: 'Blue Tang' } ] },
	] );
	const late = Lookup.transition( state, { type: 'reject', requestId: 1 } );
	assert.equal( late.stale, true );
	assert.equal( late.state.status, 'results' );
} );

test( 'closing or clearing drops an answer still on its way', () => {
	const state = run( [ { type: 'search', query: 'blue' }, { type: 'clear' } ] );
	const late = Lookup.transition( state, { type: 'resolve', requestId: 1, rows: [ { title: 'Blue Tang' } ] } );
	assert.equal( late.stale, true );
	assert.equal( late.state.status, 'idle' );
} );

test( 'unknown moves are refused with a message', () => {
	const result = Lookup.transition( Lookup.initial(), { type: 'explode' } );
	assert.equal( result.ok, false );
	assert.match( result.reason, /Cannot "explode"/ );
} );

test( 'the lists cannot be changed by mistake', () => {
	assert.ok( Object.isFrozen( Lookup.STATES ) );
	assert.ok( Object.isFrozen( Lookup.MOVES ) );
	assert.ok( Object.isFrozen( Lookup.MOVES.loading ) );
} );
