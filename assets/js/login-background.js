(() => {
    const panel = document.getElementById('prism-login-background')
    if (!panel) return
    const form = panel.closest('form')
    const {login_background: id, login_style: style} = form.elements
    const preview = panel.querySelector('img')
    const pick = panel.querySelector('[data-pick-background]')
    const reset = panel.querySelector('[data-reset-background]')
    const status = panel.querySelector('[role=status]')
    const link = panel.querySelector('a')

    function updateLinks() {
        for (const anchor of form.querySelectorAll('.prism-scenes a, #prism-login-background a')) {
            const url = new URL(anchor.href)
            if (anchor === link) url.searchParams.set('prism_login', style.value)
            url.searchParams.set('prism_background', id.value)
            anchor.href = url.href
        }
    }
    function select(item) {
        id.value = item?.id || 0
        pick.textContent = item ? '更换图片' : '上传或选择图片'
        reset.hidden = preview.hidden = !item
        if (item) preview.src = item.sizes?.medium_large?.url || item.sizes?.large?.url || item.url
        else preview.removeAttribute('src')
        status.hidden = false
        status.textContent = item ? '保存更改后，新背景将在登录页生效。' : '保存更改后将恢复内置背景，媒体库原图会保留。'
        updateLinks()
    }
    pick.onclick = () => prismPickImage('选择登录页背景图片', select)
    reset.onclick = () => { select(null); pick.focus() }
    for (const radio of style) radio.addEventListener('change', updateLinks)
})()
