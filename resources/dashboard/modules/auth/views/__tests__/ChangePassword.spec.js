import { describe, it, expect, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { ApiError } from '../../../../shared/api.js';
import { useAuthStore } from '../../stores/auth.js';
import ChangePassword from '../ChangePassword.vue';

async function fill(wrapper, current = 'old-password', next = 'new-password', confirmation = next) {
    await wrapper.find('input[name="current_password"]').setValue(current);
    await wrapper.find('input[name="password"]').setValue(next);
    await wrapper.find('input[name="password_confirmation"]').setValue(confirmation);
    await wrapper.find('form').trigger('submit');
    await flushPromises();
}

describe('ChangePassword.vue', () => {
    it('changes the password with the current one, says so and clears the form', async () => {
        const auth = useAuthStore();
        auth.changePassword = vi.fn(async () => {});
        const wrapper = mount(ChangePassword);

        await fill(wrapper);

        expect(auth.changePassword).toHaveBeenCalledWith({
            current_password: 'old-password', password: 'new-password', password_confirmation: 'new-password',
        });
        expect(wrapper.find('[role="status"]').text()).toContain('Your password is changed');
        expect(wrapper.find('input[name="current_password"]').element.value).toBe('');
    });

    it('shows the first refusal inline', async () => {
        const auth = useAuthStore();
        auth.changePassword = vi.fn(async () => {
            throw new ApiError('x', 422, { errors: { current_password: ['The provided password does not match your current password.'] } });
        });
        const wrapper = mount(ChangePassword);

        await fill(wrapper, 'wrong');

        expect(wrapper.find('.field__error').text()).toBe('The provided password does not match your current password.');
        expect(wrapper.find('[role="status"]').exists()).toBe(false);
    });
});
