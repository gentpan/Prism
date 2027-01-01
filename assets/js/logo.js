(() => {
    const panel = document.getElementById('prism-logo')
    if (!panel) return
    const {logo_mode: mode, logo_url: url, logo_id: id, logo_user: user} = panel.closest('form').elements
    const preview = panel.querySelector('img')
    const wave = panel.querySelector('svg')
    const warning = panel.querySelector('[role=status]')
    let timer
    function update() {
        clearTimeout(timer)
        for (const group of panel.querySelectorAll('[data-source]')) {
            group.hidden = group.dataset.source !== mode.value
            for (const input of group.querySelectorAll('input,select')) input.disabled = group.hidden
        }
        url.required = !url.disabled
        const src = mode.value === 'avatar' ? user.selectedOptions[0]?.dataset.avatar :
            mode.value === 'image' && url.validity.valid ? url.value : ''
        preview.hidden = true
        wave.removeAttribute('hidden')
        warning.hidden = true
        if (src) preview.src = src
        else preview.removeAttribute('src')
    }
    preview.onload = () => {
        preview.hidden = false
        wave.setAttribute('hidden', '')
    }
    preview.onerror = () => {
        if (!preview.hasAttribute('src')) return
        preview.hidden = true
        wave.removeAttribute('hidden')
        warning.hidden = false
    }
    for (const radio of mode) radio.onchange = update
    user.onchange = update
    url.oninput = () => {
        id.value = '0'
        clearTimeout(timer)
        timer = setTimeout(update, 350)
    }
    panel.querySelector('[data-logo-picker]')?.addEventListener('click', () => {
        const picker = wp.media({title:'选择站点 Logo', button:{text:'使用这张图片'}, library:{type:'image'}, multiple:false})
        picker.on('select', () => {
            const item = picker.state().get('selection').first().toJSON()
            id.value = item.id
            url.value = item.url
            update()
        })
        picker.open()
    })
    update()
})()
