import { describe, it, expect } from 'vitest';
import { readFileSync } from 'node:fs';
import { deriveView, nextSlot } from '../../blocks/blackjack-calculator/view-model.js';

const i18n = {
	showing: 'Showing',
	value: 'Value',
	soft: 'soft',
	outcomes: { stand: 'STAND', hit: 'HIT', double: 'DOUBLE DOWN', bust: 'BUST', blackjack: 'BLACKJACK' },
	reasons: { strongHand: 'Strong hand', busted: 'Your hand has busted' },
};
const card = (rank, suit = '♠') => ({ key: rank + suit, rank, suit, red: false });
const model = (overrides = {}) => ({
	dealerCards: [],
	playerCards: [],
	activeSlot: 'dealer',
	isCalculating: false,
	result: null,
	outcome: '',
	reason: '',
	...overrides,
});

describe('nextSlot', () => {
	it('walks dealer, player1, player2, then nothing', () => {
		expect(nextSlot(model())).toBe('dealer');
		expect(nextSlot(model({ dealerCards: [card('K')] }))).toBe('player1');
		expect(nextSlot(model({ dealerCards: [card('K')], playerCards: [card('5')] }))).toBe('player2');
		expect(nextSlot(model({ dealerCards: [card('K')], playerCards: [card('5'), card('6')] }))).toBe('');
	});
	it('goes back to the dealer when the upcard is removed', () => {
		expect(nextSlot(model({ playerCards: [card('5'), card('6')] }))).toBe('dealer');
	});
});

describe('deriveView', () => {
	it('matches the server-rendered initial view', () => {
		const fixture = JSON.parse(readFileSync(new URL('../fixtures/initial-view.json', import.meta.url), 'utf8'));
		expect(deriveView(model(), i18n)).toEqual(fixture);
	});
	it('shows only the slots that still need a card', () => {
		const view = deriveView(model({ dealerCards: [card('K')], playerCards: [card('5')], activeSlot: 'player2' }), i18n);
		expect(view.show).toEqual({ dealer: false, player1: false, player2: true, hit: false });
		expect(view.active.player2).toBe(true);
		expect(view.dealerText).toBe('Showing: 10');
		expect(view.playerText).toBe('Value: 5');
	});
	it('marks soft hands, busts and blackjack', () => {
		const dealerCards = [card('K')];
		expect(deriveView(model({ dealerCards, playerCards: [card('A'), card('6')] }), i18n).playerText).toBe('Value: 17 (soft)');
		const bust = deriveView(model({ dealerCards, playerCards: [card('K'), card('Q'), card('5')] }), i18n);
		expect(bust).toMatchObject({ playerText: 'Value: 25 (BUST)', playerBust: true, hitDisabled: true });
		const blackjack = deriveView(model({ dealerCards, playerCards: [card('A'), card('K', '♥')] }), i18n);
		expect(blackjack).toMatchObject({ playerText: 'BLACKJACK', playerBlackjack: true, hitDisabled: true });
	});
	it('enables hit only for a playable hand that is not calculating', () => {
		const table = { dealerCards: [card('K')], playerCards: [card('5'), card('6')], activeSlot: '' };
		expect(deriveView(model(table), i18n).hitDisabled).toBe(false);
		expect(deriveView(model({ ...table, isCalculating: true }), i18n).hitDisabled).toBe(true);
		expect(deriveView(model({ ...table, dealerCards: [] }), i18n).hitDisabled).toBe(true);
	});
	it('shows the hit slot while a hit card is being picked', () => {
		const view = deriveView(model({ dealerCards: [card('K')], playerCards: [card('5'), card('6')], activeSlot: 'hit' }), i18n);
		expect(view.show.hit).toBe(true);
		expect(view.active.hit).toBe(true);
	});
	it('formats the result', () => {
		const view = deriveView(
			model({ result: { playerWin: 42.345, dealerWin: 50, push: 7.655 }, outcome: 'double', reason: 'strongHand' }),
			i18n
		);
		expect(view).toMatchObject({
			showResult: true,
			playerPct: '42.3%',
			dealerPct: '50.0%',
			pushPct: '7.7%',
			outcomeLabel: 'DOUBLE DOWN',
			outcomeClass: 'bs-bjc-recommendation-action bs-bjc-double-down',
			reasonText: 'Strong hand',
		});
	});
	it('falls back to the raw key when a translation is missing', () => {
		const view = deriveView(model({ result: { playerWin: 0, dealerWin: 100, push: 0 }, outcome: 'split', reason: 'nope' }), {});
		expect(view.outcomeLabel).toBe('split');
		expect(view.reasonText).toBe('');
	});
});
