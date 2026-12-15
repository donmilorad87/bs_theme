import { describe, it, expect } from 'vitest';
import {
	RANKS,
	createShoe,
	handValue,
	optimalPlay,
	runSimulation,
	simulateRound,
} from '../../blocks/blackjack-calculator/engine.js';

/** Small seeded PRNG so simulation tests are repeatable. */
function seeded(seed) {
	let a = seed;
	return () => {
		a = (a + 0x6d2b79f5) | 0;
		let t = Math.imul(a ^ (a >>> 15), 1 | a);
		t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
		return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
	};
}

const round = (overrides) =>
	simulateRound({
		shoe: createShoe(1),
		playerValue: 18,
		upcardRank: '6',
		dealerHitsSoft17: true,
		random: () => 0,
		...overrides,
	});

describe('handValue', () => {
	it('adds hard totals', () => {
		expect(handValue(['10', '7'])).toEqual({ value: 17, soft: false, bust: false, blackjack: false });
	});
	it('counts an ace as 11 while it fits', () => {
		expect(handValue(['A', '6'])).toMatchObject({ value: 17, soft: true });
	});
	it('drops aces to 1 to avoid a bust', () => {
		expect(handValue(['A', 'A', '9'])).toMatchObject({ value: 21, soft: true });
		expect(handValue(['A', '9', '5'])).toMatchObject({ value: 15, soft: false });
	});
	it('flags a bust', () => {
		expect(handValue(['K', 'Q', '2'])).toMatchObject({ value: 22, bust: true });
	});
	it('flags blackjack only for two cards', () => {
		expect(handValue(['A', 'K']).blackjack).toBe(true);
		expect(handValue(['7', '7', '7']).blackjack).toBe(false);
	});
	it('handles an empty hand and unknown ranks', () => {
		expect(handValue([])).toMatchObject({ value: 0, bust: false });
		expect(handValue(['X', '5']).value).toBe(5);
	});
});

describe('createShoe', () => {
	it('holds four of each rank per deck', () => {
		expect(createShoe(1)).toHaveLength(52);
		expect(createShoe(6).filter((rank) => rank === 'A')).toHaveLength(24);
	});
	it('falls back to one deck for a bad count', () => {
		expect(createShoe(0)).toHaveLength(52);
		expect(createShoe('abc')).toHaveLength(52);
	});
});

describe('simulateRound', () => {
	// random() = 0 always draws the next card in shoe order, which starts with aces.
	it('dealer wins with a higher total', () => {
		expect(round({ upcardRank: 'K', playerValue: 20 })).toBe('dealer');
	});
	it('pushes on equal totals', () => {
		expect(round({ upcardRank: 'K', playerValue: 21 })).toBe('push');
	});
	it('dealer hits soft 17 when the rule is on', () => {
		expect(round({ dealerHitsSoft17: true })).toBe('push');
	});
	it('dealer stands on soft 17 when the rule is off', () => {
		expect(round({ dealerHitsSoft17: false })).toBe('player');
	});
	it('player wins when the dealer busts', () => {
		// 6 + king (index 49) + queen (index 46) = 26.
		const picks = [0.95, 0.9];
		expect(round({ random: () => picks.shift(), playerValue: 12 })).toBe('player');
	});
});

describe('runSimulation', () => {
	it('returns percentages that add up to 100', async () => {
		const result = await runSimulation(
			{ deckCount: 6, playerValue: 20, upcardRank: '6', dealerHitsSoft17: true, random: seeded(1) },
			2000
		);
		expect(result.playerWin + result.dealerWin + result.push).toBeCloseTo(100, 5);
		expect(result.playerWin).toBeGreaterThan(60);
	});
	it('gives a weak hand worse odds than a strong one', async () => {
		const options = { deckCount: 6, upcardRank: '10', dealerHitsSoft17: true };
		const weak = await runSimulation({ ...options, playerValue: 13, random: seeded(2) }, 2000);
		const strong = await runSimulation({ ...options, playerValue: 20, random: seeded(2) }, 2000);
		expect(strong.playerWin).toBeGreaterThan(weak.playerWin);
	});
});

describe('optimalPlay', () => {
	const play = (playerRanks, upcardRank, surrenderAllowed = false) =>
		optimalPlay({ playerRanks, upcardRank, surrenderAllowed }).action;

	it('hits low totals and stands on 17+', () => {
		expect(play(['5', '3'], '10')).toBe('hit');
		expect(play(['10', '7'], '10')).toBe('stand');
	});
	it('stands on 12-16 against a weak dealer, hits against a strong one', () => {
		expect(play(['10', '2'], '4')).toBe('stand');
		expect(play(['10', '2'], '2')).toBe('hit');
		expect(play(['10', '5'], '6')).toBe('stand');
		expect(play(['10', '5'], '9')).toBe('hit');
	});
	it('doubles 11, 10 and 9 only with two cards', () => {
		expect(play(['6', '5'], 'K')).toBe('double');
		expect(play(['6', '4'], '9')).toBe('double');
		expect(play(['6', '4'], '10')).toBe('hit');
		expect(play(['5', '4'], '5')).toBe('double');
		expect(play(['2', '4', '5'], '6')).toBe('hit');
	});
	it('always splits aces and eights', () => {
		expect(play(['A', 'A'], '10')).toBe('split');
		expect(play(['8', '8'], '10')).toBe('split');
	});
	it('splits nines except against 7, 10 and ace', () => {
		expect(play(['9', '9'], '6')).toBe('split');
		expect(play(['9', '9'], '7')).toBe('stand');
		expect(play(['9', '9'], 'A')).toBe('stand');
	});
	it('surrenders only when allowed', () => {
		expect(play(['10', '6'], '10', true)).toBe('surrender');
		expect(play(['10', '6'], '10', false)).toBe('hit');
		expect(play(['10', '5'], '10', true)).toBe('surrender');
		expect(play(['10', '5'], '9', true)).toBe('hit');
	});
	it('plays soft hands', () => {
		expect(play(['A', '6'], '6')).toBe('hit');
		expect(play(['A', '7'], '9')).toBe('hit');
		expect(play(['A', '7'], '6')).toBe('stand');
		expect(play(['A', '8'], '10')).toBe('stand');
	});
	it('returns a reason key for every action', () => {
		for (const rank of RANKS) {
			expect(optimalPlay({ playerRanks: ['10', '6'], upcardRank: rank, surrenderAllowed: true }).reason).toMatch(/^[a-zA-Z]+$/);
		}
	});
});
