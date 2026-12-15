// Message template editor: live length of the SMS text (GSM-7: 160 / 153 per part, Unicode: 70 / 67), the same
// counting as Notify\SmsText on the server.

const BASIC = '@£$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !"#¤%&\'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà';
const EXTENDED = '^{}\\[~]|€\f';

export function analyse(text) {
	let units = 0;
	let gsm = true;
	for (const char of text) {
		if (BASIC.includes(char)) {
			units += 1;
		} else if (EXTENDED.includes(char)) {
			units += 2;
		} else {
			gsm = false;
			break;
		}
	}
	if (!gsm) {
		units = text.length;
	}
	const single = gsm ? 160 : 70;
	const per = units > single ? (gsm ? 153 : 67) : single;
	return { gsm, units, per, segments: units === 0 ? 0 : Math.ceil(units / per) };
}

const field = document.querySelector('[data-bs-store-sms]');
const output = document.querySelector('[data-bs-store-sms-count]');
if (field && output) {
	const show = () => {
		const info = analyse(field.value);
		output.textContent = (info.gsm ? output.dataset.gsm : output.dataset.ucs)
			.replace('%1$d', String(info.units))
			.replace('%2$d', String(info.segments))
			.replace('%3$d', String(info.per));
	};
	field.addEventListener('input', show);
	show();
}
