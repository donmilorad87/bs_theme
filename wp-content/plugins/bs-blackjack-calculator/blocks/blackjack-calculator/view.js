/**
 * BS Blackjack Calculator — frontend (WordPress Interactivity API).
 *
 * Each block keeps its own table in its context, so several calculators on
 * one page do not share cards. The maths lives in engine.js, the display
 * rules in view-model.js; this file only reacts to clicks.
 */
import { store, getContext, getElement } from '@wordpress/interactivity';
import { SUITS, handValue, optimalPlay, runSimulation } from 'bs-blackjack-calculator/engine';
import { deriveView, nextSlot } from 'bs-blackjack-calculator/view-model';

const MOBILE_QUERY = '(max-width: 767px)';
const SIMULATION_ROUNDS = 4000;
const RED_SUITS = ['hearts', 'diamonds'];
// Fixed odds for hands that need no simulation (blackjack: after the dealer peek).
const BUST_RESULT = { playerWin: 0, dealerWin: 100, push: 0 };
const BLACKJACK_RESULT = { playerWin: 92, dealerWin: 4, push: 4 };

const { state } = store('bs/blackjack-calculator', {
	state: {
		get isRankSelected() {
			const context = getContext();
			return context.rank === context.selectedRank;
		},
	},
	actions: {
		selectSlot() {
			const context = getContext();
			context.activeSlot = context.slotId;
			refresh(context);
			openPickerOnMobile(context);
		},
		selectRank() {
			const context = getContext();
			context.selectedRank = context.rank;
		},
		selectSuit() {
			const context = getContext();
			if (!context.selectedRank || !context.activeSlot) {
				return;
			}
			const card = {
				key: context.selectedRank + SUITS[context.suit],
				rank: context.selectedRank,
				suit: SUITS[context.suit],
				red: RED_SUITS.includes(context.suit),
			};
			if (cardsOnTable(context).some((dealt) => dealt.key === card.key)) {
				calculatorRoot().querySelector('.bs-bjc-dialog')?.showModal();
				return;
			}
			const hand = context.activeSlot === 'dealer' ? 'dealerCards' : 'playerCards';
			context[hand] = [...context[hand], card];
			context.activeSlot = nextSlot(context);
			setPicker(context, false);
			recalculate(context);
		},
		removeCard() {
			const context = getContext();
			const keep = (dealt) => dealt.key !== context.card.key;
			context.dealerCards = context.dealerCards.filter(keep);
			context.playerCards = context.playerCards.filter(keep);
			context.activeSlot = nextSlot(context);
			recalculate(context);
		},
		hit() {
			const context = getContext();
			if (context.view.hitDisabled) {
				return;
			}
			context.activeSlot = 'hit';
			refresh(context);
			openPickerOnMobile(context);
		},
		newHand() {
			clearTable(getContext());
		},
		setDecks(event) {
			const context = getContext();
			context.deckCount = parseInt(event.target.value, 10) || context.deckCount;
			clearTable(context);
		},
		toggleSurrender(event) {
			const context = getContext();
			context.surrenderAllowed = event.target.checked;
			recalculate(context);
		},
		toggleSoft17(event) {
			const context = getContext();
			context.dealerHitsSoft17 = event.target.checked;
			recalculate(context);
		},
		closePicker() {
			setPicker(getContext(), false);
		},
		closePickerOnBackdrop(event) {
			if (event.target === getElement().ref) {
				setPicker(getContext(), false);
			}
		},
		closePickerOnEscape(event) {
			const context = getContext();
			if (event.key === 'Escape' && context.pickerOpen) {
				setPicker(context, false);
			}
		},
		closeDialog() {
			getElement().ref.closest('dialog')?.close();
		},
		closeDialogOnBackdrop(event) {
			const dialog = getElement().ref;
			if (event.target === dialog) {
				dialog.close();
			}
		},
	},
});

function calculatorRoot() {
	return getElement().ref.closest('.bs-bjc-calculator');
}

function cardsOnTable(context) {
	return [...context.dealerCards, ...context.playerCards];
}

function refresh(context) {
	context.view = deriveView(context, state.i18n || {});
}

function setPicker(context, open) {
	context.pickerOpen = open;
	context.selectedRank = '';
	// The bottom sheet covers the page on mobile; stop the page behind it from scrolling.
	document.body.style.overflow = open ? 'hidden' : '';
}

function openPickerOnMobile(context) {
	if (window.matchMedia(MOBILE_QUERY).matches) {
		setPicker(context, true);
	}
}

function clearTable(context) {
	context.dealerCards = [];
	context.playerCards = [];
	context.activeSlot = 'dealer';
	recalculate(context);
}

function showResult(context, result, outcome, reason) {
	Object.assign(context, { result, outcome, reason, isCalculating: false });
	refresh(context);
}

/**
 * Recomputes odds and advice for the cards on the table. Every call gets a
 * run id; a simulation that finishes after the table changed again is dropped.
 */
async function recalculate(context) {
	const run = ++context.runId;
	const upcard = context.dealerCards[0];
	const playerRanks = context.playerCards.map((card) => card.rank);
	const hand = handValue(playerRanks);

	if (!upcard || playerRanks.length < 2) {
		showResult(context, null, '', '');
		return;
	}
	if (hand.bust) {
		showResult(context, BUST_RESULT, 'bust', 'busted');
		return;
	}
	if (hand.blackjack) {
		showResult(context, BLACKJACK_RESULT, 'blackjack', 'congratulations');
		return;
	}

	Object.assign(context, { result: null, isCalculating: true });
	refresh(context);
	const result = await runSimulation(
		{
			deckCount: context.deckCount,
			playerValue: hand.value,
			upcardRank: upcard.rank,
			dealerHitsSoft17: context.dealerHitsSoft17,
		},
		SIMULATION_ROUNDS
	);
	if (run !== context.runId) {
		return;
	}
	const advice = optimalPlay({ playerRanks, upcardRank: upcard.rank, surrenderAllowed: context.surrenderAllowed });
	showResult(context, result, advice.action, advice.reason);
}
