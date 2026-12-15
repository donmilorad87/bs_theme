/**
 * Seconds as m:ss (65 becomes "1:05"). Mirrors ReadPageService::format_clock().
 *
 * @param {number} seconds
 * @return {string}
 */
export function formatClock(seconds) {
	const whole = Number.isFinite(seconds) && seconds > 0 ? Math.floor(seconds) : 0;
	return `${Math.floor(whole / 60)}:${String(whole % 60).padStart(2, '0')}`;
}
