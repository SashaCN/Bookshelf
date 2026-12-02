import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { i18n } from '@/i18n'
import PasswordInput from './PasswordInput.vue'

function make() {
  return mount(PasswordInput, {
    props: { modelValue: 'secret' },
    attrs: { id: 'pw', autocomplete: 'new-password', minlength: 8, 'aria-describedby': 'pw-hint' },
    global: { plugins: [i18n] },
  })
}

describe('PasswordInput', () => {
  it('hides the value by default and forwards attributes to the input', () => {
    const wrapper = make()
    const input = wrapper.get('input')
    expect(input.attributes('type')).toBe('password')
    expect(input.attributes('id')).toBe('pw')
    expect(input.attributes('autocomplete')).toBe('new-password')
    expect(input.attributes('minlength')).toBe('8')
    expect(input.attributes('aria-describedby')).toBe('pw-hint')
    expect(wrapper.attributes('id')).toBeUndefined()
  })

  it('toggles visibility and updates the label and pressed state', async () => {
    const wrapper = make()
    const button = wrapper.get('button')
    expect(button.attributes('aria-label')).toBe('Показати пароль')
    expect(button.attributes('aria-pressed')).toBe('false')

    await button.trigger('click')
    expect(wrapper.get('input').attributes('type')).toBe('text')
    expect(button.attributes('aria-label')).toBe('Сховати пароль')
    expect(button.attributes('aria-pressed')).toBe('true')
    expect((wrapper.get('input').element as HTMLInputElement).value).toBe('secret')

    await button.trigger('click')
    expect(wrapper.get('input').attributes('type')).toBe('password')
  })

  it('uses a non-submitting button', async () => {
    const wrapper = make()
    expect(wrapper.get('button').attributes('type')).toBe('button')
  })

  it('supports v-model', async () => {
    const wrapper = make()
    await wrapper.get('input').setValue('changed')
    expect(wrapper.emitted('update:modelValue')?.[0]).toEqual(['changed'])
  })
})
