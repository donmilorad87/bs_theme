/**
 * BS Blackjack Calculator — turns the table state into what the template shows.
 *
 * Kept free of DOM and WordPress so it can be unit tested. The server renders
 * the same values for an empty table (CalculatorService::initial_view()), so
 * the first paint and the hydrated page match.
 */
import { handValue } from 'bs-blackjack-calculator/engine';

const SLOT_IDS = ['dealer', 'player1', 'player2', 'hit'];

/**
 * The slot that should receive the next card, or '' when the opening deal is complete.
 *
 * @param {{dealerCards: Array, playerCards: Array}} model
 * @return {string}
 */
export function nextSlot(model) {
	if (model.dealerCards.length === 0) {
		return 'dealer';
	}
	return ['player1', 'player2'][model.playerCards.length] || '';
}

function playerText(hand, hasCards, i18n) {
	if (!hasCards) {
		return '';
	}
	if (hand.blackjack) {
		return i18n.outcomes?.blackjack || 'BLACKJACK';
	}
	const note = (hand.bust && (i18n.outcomes?.bust || 'BUST')) || (hand.soft && (i18n.soft || 'soft')) || '';
	return `${i18n.value || 'Value'}: ${hand.value}` + (note ? ` (${note})` : '');
}

function visibleSlots(model) {
	const players = model.playerCards.length;
	return { dealer: model.dealerCards.length === 0, player1: players < 1, player2: players < 2, hit: model.activeSlot === 'hit' };
}

/**
 * @param {{dealerCards: Array, playerCards: Array, activeSlot: string, isCalculating: boolean, result: ?Object, outcome: string, reason: string}} model
 * @param {Object} i18n Translated strings from the server.
 * @return {Object} Flat values the directives bind to.
 */
export function deriveView(model, i18n) {
	const dealer = handValue(model.dealerCards.map((card) => card.rank));
	const player = handValue(model.playerCards.map((card) => card.rank));
	const playable = model.dealerCards.length > 0 && model.playerCards.length >= 2;
	const result = model.result || { playerWin: 0, dealerWin: 0, push: 0 };
	const percent = (number) => `${number.toFixed(1)}%`;
	const outcomeSlug = model.outcome === 'double' ? 'double-down' : model.outcome;

	return {
		show: visibleSlots(model),
		active: Object.fromEntries(SLOT_IDS.map((slot) => [slot, model.activeSlot === slot])),
		hitDisabled: !playable || model.isCalculating || player.bust || player.blackjack,
		dealerText: model.dealerCards.length ? `${i18n.showing || 'Showing'}: ${dealer.value}` : '',
		playerText: playerText(player, model.playerCards.length > 0, i18n),
		playerBust: player.bust,
		playerBlackjack: player.blackjack,
		showResult: Boolean(model.result),
		playerPct: percent(result.playerWin),
		dealerPct: percent(result.dealerWin),
		pushPct: percent(result.push),
		outcomeLabel: model.outcome ? i18n.outcomes?.[model.outcome] || model.outcome : '',
		outcomeClass: 'bs-bjc-recommendation-action' + (outcomeSlug ? ` bs-bjc-${outcomeSlug}` : ''),
		reasonText: i18n.reasons?.[model.reason] || '',
	};
}
