(() => {
    const field = document.querySelector('.prism-voices .speech-settings')
    if (!field) return
    const prompts = field.querySelectorAll('.speech-prompt')
    function update() {
        const choice = field.querySelector('[name=asr_model]:checked')?.value
        const voice = field.querySelector('[name=voice]:checked')?.closest('label').textContent.trim()
        for (const item of prompts) {
            if (item.dataset.model) {
                item.hidden = item.dataset.model !== choice
            } else {
                const text = item.querySelector('textarea')
                if (voice && text) text.value = text.defaultValue.replace('【普通话、四川话、山东话三选一】', voice)
            }
            const status = item.querySelector('[role=status]')
            if (status) status.textContent = ''
        }
    }
    for (const item of prompts) {
        const button = item.querySelector('.speech-copy')
        if (!button) continue
        const text = item.querySelector('textarea')
        const status = item.querySelector('[role=status]')
        button.hidden = false
        button.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(text.value)
                status.textContent = '已复制'
            } catch {
                item.querySelector('details').open = true
                text.focus()
                text.select()
                status.textContent = '已选中，请手动复制'
            }
        })
    }
    field.addEventListener('change', update)
    window.addEventListener('pageshow', update)
    update()
})()
