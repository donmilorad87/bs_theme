/**
 * AjaxClient — single responsibility: POST a FormData / URLSearchParams
 * body to wp-admin/admin-ajax.php and return the typed discriminated
 * response. All admin AJAX flows in every per-page bundle go through
 * this one class.
 */

import type { AjaxPayload, AjaxResult } from '@shared-types/admin-ajax.ts';

export default class AjaxClient {
	private readonly ajaxUrl: string;
	private readonly nonce: string;

	public constructor(ajaxUrl: string, nonce: string) {
		this.ajaxUrl = ajaxUrl;
		this.nonce = nonce;
	}

	public getNonce(): string {
		return this.nonce;
	}

	public async postForm<TData extends AjaxPayload = AjaxPayload>(
		formData: FormData,
	): Promise<AjaxResult<TData>> {
		try {
			const response = await fetch(this.ajaxUrl, {
				method: 'POST',
				body: formData,
			});
			return (await response.json()) as AjaxResult<TData>;
		} catch (err) {
			const message = err instanceof Error ? err.message : 'Network error';
			return { success: false, data: { message } };
		}
	}

	public async post<TData extends AjaxPayload = AjaxPayload>(
		action: string,
		inputJson: string | null = null,
	): Promise<AjaxResult<TData>> {
		const fd = new FormData();
		fd.append('action', action);
		fd.append('nonce', this.nonce);
		if (inputJson !== null) {
			fd.append('input', inputJson);
		}
		return this.postForm<TData>(fd);
	}

	public async postUrlEncoded<TData extends AjaxPayload = AjaxPayload>(
		action: string,
		extra: Readonly<Record<string, string>>,
	): Promise<AjaxResult<TData>> {
		const params = new URLSearchParams({
			action,
			nonce: this.nonce,
			...extra,
		});
		try {
			const response = await fetch(this.ajaxUrl, {
				method: 'POST',
				body: params,
			});
			return (await response.json()) as AjaxResult<TData>;
		} catch (err) {
			const message = err instanceof Error ? err.message : 'Network error';
			return { success: false, data: { message } };
		}
	}
}
