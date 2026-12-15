/**
 * BS Blackjack Calculator — game maths. No DOM, no WordPress: only numbers.
 *
 * Ported from the BlackjackCalculator class of bonusfinder-blackjack-odds-calculator.
 */

export const RANKS = ['A', '2', '3', '4', '5', '6', '7', '8', '9', '10', 'J', 'Q', 'K'];

export const SUITS = { spades: '♠', hearts: '♥', diamonds: '♦', clubs: '♣' };

const RANK_VALUES = { A: 11, 2: 2, 3: 3, 4: 4, 5: 5, 6: 6, 7: 7, 8: 8, 9: 9, 10: 10, J: 10, Q: 10, K: 10 };

const CARDS_PER_RANK = 4;
// A dealer cannot draw more than this before reaching 17 (worst case is a run of aces and twos).
const MAX_DEALER_DRAWS = 12;
const CHUNK_SIZE = 400;

/**
 * Value of a hand given as a list of ranks. Unknown ranks count as 0.
 *
 * @param {string[]} ranks
 * @return {{value: number, soft: boolean, bust: boolean, blackjack: boolean}}
 */
export function handValue(ranks) {
	let value = 0;
	let aces = 0;
	for (const rank of ranks) {
		value += RANK_VALUES[rank] || 0;
		aces += rank === 'A' ? 1 : 0;
	}
	// An ace drops from 11 to 1 for as long as the hand would otherwise bust.
	for (let i = 0; i < ranks.length && value > 21 && aces > 0; i++) {
		value -= 10;
		aces--;
	}
	return { value, soft: aces > 0 && value <= 21, bust: value > 21, blackjack: ranks.length === 2 && value === 21 };
}

/**
 * A shoe as a flat list of ranks (suits do not matter to the dealer).
 *
 * @param {number} deckCount
 * @return {string[]}
 */
export function createShoe(deckCount) {
	const decks = Number.isInteger(Number(deckCount)) && Number(deckCount) > 0 ? Number(deckCount) : 1;
	return RANKS.flatMap((rank) => Array(CARDS_PER_RANK * decks).fill(rank));
}

/** Draws one random card: swaps it into position `drawn` so it cannot be drawn again this round. */
function draw(shoe, drawn, random) {
	const pick = drawn + Math.floor(random() * (shoe.length - drawn));
	[shoe[drawn], shoe[pick]] = [shoe[pick], shoe[drawn]];
	return shoe[drawn];
}

/**
 * Plays the dealer's hand once against a fixed player total.
 *
 * shortcut: the shoe still holds the cards already on the table (as in the
 * original); remove them from the shoe if exact odds are ever needed.
 *
 * @param {{shoe: string[], playerValue: number, upcardRank: string, dealerHitsSoft17: boolean, random: function(): number}} round
 * @return {'player'|'dealer'|'push'}
 */
export function simulateRound({ shoe, playerValue, upcardRank, dealerHitsSoft17, random }) {
	const dealerRanks = [upcardRank, draw(shoe, 0, random)];
	let dealer = handValue(dealerRanks);
	for (let drawn = 1; drawn < MAX_DEALER_DRAWS; drawn++) {
		const mustHit = dealer.value < 17 || (dealer.value === 17 && dealer.soft && dealerHitsSoft17);
		if (!mustHit) {
			break;
		}
		dealerRanks.push(draw(shoe, drawn, random));
		dealer = handValue(dealerRanks);
	}
	if (dealer.bust || dealer.value < playerValue) {
		return 'player';
	}
	return dealer.value > playerValue ? 'dealer' : 'push';
}

/**
 * Monte-Carlo estimate of the outcome, in percent. Runs in chunks and
 * yields to the browser between them so the page stays responsive.
 *
 * @param {{deckCount: number, playerValue: number, upcardRank: string, dealerHitsSoft17: boolean, random?: function(): number}} options
 * @param {number} iterations
 * @return {Promise<{playerWin: number, dealerWin: number, push: number}>}
 */
export async function runSimulation(options, iterations = 4000) {
	const round = { ...options, shoe: createShoe(options.deckCount), random: options.random || Math.random };
	const wins = { player: 0, dealer: 0, push: 0 };
	for (let done = 0; done < iterations; done += CHUNK_SIZE) {
		const chunkEnd = Math.min(done + CHUNK_SIZE, iterations);
		for (let i = done; i < chunkEnd; i++) {
			wins[simulateRound(round)]++;
		}
		await new Promise((resolve) => setTimeout(resolve, 0));
	}
	const percent = (count) => (count / iterations) * 100;
	return { playerWin: percent(wins.player), dealerWin: percent(wins.dealer), push: percent(wins.push) };
}

function hardPlay(value, upcard) {
	if (value <= 11) {
		return { action: 'hit', reason: 'lowHand' };
	}
	if (value >= 17) {
		return { action: 'stand', reason: 'strongHand' };
	}
	const dealerWeak = upcard <= 6 && upcard >= (value === 12 ? 4 : 2);
	return dealerWeak ? { action: 'stand', reason: 'dealerBust' } : { action: 'hit', reason: 'dealerStrong' };
}

function doublePlay(value, upcard) {
	if (value === 11) {
		return { action: 'double', reason: 'doubleExcellent' };
	}
	if (value === 10 && upcard <= 9) {
		return { action: 'double', reason: 'doubleGood' };
	}
	if (value === 9 && upcard >= 3 && upcard <= 6) {
		return { action: 'double', reason: 'doubleFavorable' };
	}
	return null;
}

function splitPlay(pairRank, upcard) {
	if (pairRank === 'A') {
		return { action: 'split', reason: 'splitAces' };
	}
	if (pairRank === '8') {
		return { action: 'split', reason: 'splitEights' };
	}
	if (pairRank === '9' && upcard !== 7 && upcard <= 9) {
		return { action: 'split', reason: 'splitNines' };
	}
	if (['7', '6', '3', '2'].includes(pairRank) && upcard <= 7) {
		return { action: 'split', reason: 'splitWeakDealer' };
	}
	return null;
}

function surrenderPlay(value, upcard) {
	if (value === 16 && upcard >= 9) {
		return { action: 'surrender', reason: 'surrenderStrong' };
	}
	if (value === 15 && upcard === 10) {
		return { action: 'surrender', reason: 'surrenderTen' };
	}
	return null;
}

function softPlay(value, upcard) {
	if (value <= 17) {
		return { action: 'hit', reason: 'softImprove' };
	}
	return value === 18 && upcard >= 9 ? { action: 'hit', reason: 'softEighteen' } : null;
}

/**
 * Basic-strategy advice. Later rules override earlier ones, as in the original.
 *
 * @param {{playerRanks: string[], upcardRank: string, surrenderAllowed: boolean}} table
 * @return {{action: 'stand'|'hit'|'double'|'split'|'surrender', reason: string}}
 */
export function optimalPlay({ playerRanks, upcardRank, surrenderAllowed }) {
	const hand = handValue(playerRanks);
	const upcard = handValue([upcardRank]).value;
	const twoCards = playerRanks.length === 2;
	const isPair = twoCards && playerRanks[0] === playerRanks[1];
	// The original let the soft rule turn a pair of aces (soft 12) into HIT; aces are always split.
	const isSoftNonAcePair = hand.soft && !(isPair && playerRanks[0] === 'A');

	return (
		(isSoftNonAcePair && softPlay(hand.value, upcard)) ||
		(twoCards && surrenderAllowed && surrenderPlay(hand.value, upcard)) ||
		(isPair && splitPlay(playerRanks[0], upcard)) ||
		(twoCards && doublePlay(hand.value, upcard)) ||
		hardPlay(hand.value, upcard)
	);
}
