// Share one request across all previews created in the same render.
const prismPickerImage = (() => {
    const pending = new Map()
    const current = new WeakMap()
    let batch = []
    async function load() {
        const keys = batch
        batch = []
        try {
            const body = new URLSearchParams({action:'prism_picker', nonce:prismMenuIcons.nonce, keys:keys.join(',')})
            const response = await fetch(window.ajaxurl, {method:'POST', body})
            const art = await response.json()
            for (const key of keys) {
                const [code, style] = key.split('/')
                if (!art[key]) continue
                prismMenuIcons.icons[code][1][style] = art[key]
                for (const img of pending.get(key)) {
                    if (current.get(img) === key) img.src = art[key]
                }
            }
        } catch (error) {
            console.warn('Prism 图标加载失败', error)
        } finally {
            for (const key of keys) pending.delete(key)
        }
    }
    return (img, code, style) => {
        const key = code + '/' + style
        current.set(img, key)
        if (!code) return
        const uri = prismMenuIcons.icons[code][1][style]
        if (uri) {
            img.src = uri
            return
        }
        if (!pending.has(key)) {
            pending.set(key, [])
            if (!batch.length) queueMicrotask(load)
            batch.push(key)
        }
        pending.get(key).push(img)
    }
})()

document.addEventListener('DOMContentLoaded', () => {
    const menu = document.getElementById('menu-to-edit')
    const site = document.querySelector('.prism-icons #prism-menu-defaults')
    const social = document.getElementById('prism-social-list')
    const term = document.getElementById('prism-category-field')
    const dialog = document.getElementById('prism-icon-library')
    const editor = term || social || menu || site
    if (!editor || !dialog) return
    const form = editor.closest('form')
    if (menu) {
        const template = document.getElementById('prism-menu-controls')
        if (!template || !form) return
        menu.before(template.content)
    }
    const defaults = document.getElementById(social ? 'prism-social-defaults' : 'prism-menu-defaults')
    const samples = defaults?.querySelector('.prism-social-preview div')
    const {icons, matches} = prismMenuIcons
    const keys = Object.keys(icons)
    const known = key => Object.prototype.hasOwnProperty.call(icons, key)
    const grid = dialog.querySelector('.prism-library-grid')
    const nav = dialog.querySelector('nav')
    const search = dialog.querySelector('input')
    const empty = dialog.querySelector('.prism-library-empty')
    const reset = dialog.querySelector('.prism-icon-reset')
    let owner, category = ''

    // In automatic mode the first preview item stands in for the current page.
    function previewStyle(style, current) {
        return style === 'auto' ? (current ? 'solid' : 'line') : style
    }

    function fieldStyle(field) {
        if (term) return 'line'
        const scope = social ? field.closest('.prism-social-row') : field
        const style = scope.querySelector('[data-look=style]').value
            || defaults.querySelector('select, input:checked').value
        return previewStyle(style, menu && field.closest('.menu-item') === menu.querySelector(':scope > .menu-item'))
    }

    function picture(code, size, style) {
        const img = new Image(size, size)
        img.alt = ''
        img.loading = 'lazy'
        prismPickerImage(img, code, style)
        return img
    }

    function tile(code, style, quick = false) {
        const label = icons[code][0]
        const button = document.createElement('button')
        button.type = 'button'
        button.dataset.icon = code
        button.title = label
        button.setAttribute('aria-label', label)
        button.append(picture(code, quick ? 21 : 32, style))
        if (!quick) {
            const text = document.createElement('span')
            text.textContent = label
            button.append(text)
        }
        return button
    }

    function state(field) {
        if (term) {
            const input = field.querySelector('textarea')
            const value = input.value.trim()
            const title = form.querySelector('[name="name"],[name="tag-name"]').value.trim() || '分类图标'
            return {input, title, code:known(value) ? value : '', custom:!!value}
        }
        if (social) {
            const row = field.closest('.prism-social-row')
            const input = row.querySelector('.prism-social-custom textarea')
            const value = input.value.trim()
            const name = row.querySelector('input')
            const alias = !value.startsWith('<') && value.split(/\s+/).find(token =>
                Object.hasOwn(prismMenuIcons.socialAliases, token))
            const code = known(value) ? value : alias ? prismMenuIcons.socialAliases[alias] : ''
            // Only clone custom artwork that PHP has already validated and rendered.
            const art = !code && value && value === input.defaultValue.trim()
                ? field.querySelector('.prism-custom-art')?.content.firstElementChild : null
            return {input, name, title:name.value.trim(), code, art, custom:!code && !!value}
        }
        const settings = field.closest('.menu-item-settings')
        const classes = settings.querySelector('.edit-menu-item-classes')
        const title = settings.querySelector('.edit-menu-item-title').value.trim()
        const tokens = classes.value.split(/\s+/).filter(Boolean)
        const selected = tokens.find(known)
        const match = 'xf-' + matches[title.toLowerCase()]
        return {classes, title, tokens, selected, code: selected || (known(match) ? match : 'xf-posts')}
    }

    function summary(container, item, style) {
        const label = container.querySelector('.prism-icon-current')
        label.replaceChildren()
        if (item.code) label.append(picture(item.code, 24, style))
        if (item.art) label.append(item.art.cloneNode(true))
        const title = item.code ? icons[item.code][0] : ''
        if (social || term) {
            label.append(title || (item.custom ? '自定义图标' : ''))
            if (container === dialog) {
                reset.hidden = true
                if (!label.textContent) label.append('点击图标即可选用')
            } else {
                container.querySelector('.prism-social-action').textContent = title || item.custom ? '更换图标' : '选择图标'
            }
            return
        }
        label.append(item.selected ? title : title ? '自动匹配 · ' + title : '自动匹配')
        container.querySelector('.prism-icon-reset').hidden = !item.selected
    }

    function refresh(field) {
        const item = state(field)
        const style = fieldStyle(field)
        summary(field, item, style)
        if (social) return
        const quick = field.querySelector('.prism-icon-quick')
        if (quick.dataset.style !== style) {
            quick.dataset.style = style
            quick.replaceChildren()
            for (const name of ['home','posts','category','tag','archive','camera','about']) {
                if (known('xf-' + name)) quick.append(tile('xf-' + name, style, true))
            }
        }
        for (const button of quick.children) {
            button.setAttribute('aria-pressed', button.dataset.icon === item.code)
        }
    }

    function choose(field, code) {
        if (term) {
            const {input} = state(field)
            input.value = code
            input.dispatchEvent(new Event('input', {bubbles:true}))
            dialog.close()
            return
        }
        if (social) {
            const {input, name} = state(field)
            input.value = code
            if (!name.value.trim()) name.value = icons[code][0]
            input.closest('details').open = false
            input.dispatchEvent(new Event('input', {bubbles:true}))
            dialog.close()
            const url = field.closest('.prism-social-row').querySelector('input[type=text][name="prism_social[url][]"]')
            if (!url.value.trim()) url.focus()
            return
        }
        const {classes, tokens} = state(field)
        const rest = tokens.filter(token => !known(token))
        if (known(code)) rest.push(code)
        classes.value = rest.join(' ')
        // Keep WordPress dirty tracking and its Cancel action in charge.
        classes.dispatchEvent(new Event('change', {bubbles:true}))
        refresh(field)
        if (dialog.open) dialog.close()
    }

    function results() {
        const query = search.value.trim().toLowerCase()
        const groupFilter = social && query ? '' : category
        const code = state(owner).code
        const style = fieldStyle(owner)
        const fragment = document.createDocumentFragment()
        for (const key of keys) {
            const [label, , group] = icons[key]
            if (groupFilter && groupFilter !== group) continue
            if (query && ![key, label, group].some(s => s.toLowerCase().includes(query))) continue
            const button = tile(key, style)
            button.setAttribute('aria-pressed', key === code)
            button.tabIndex = -1
            fragment.append(button)
        }
        grid.replaceChildren(fragment)
        grid.scrollTop = 0
        if (grid.firstChild) grid.firstChild.tabIndex = 0
        empty.hidden = !!grid.childElementCount
        dialog.querySelector('[role=status]').textContent = grid.childElementCount + ' 个图标'
        for (const button of nav.children) {
            button.setAttribute('aria-pressed', button.dataset.category === groupFilter)
        }
    }

    function browse(group) {
        category = group
        search.value = ''
        results()
    }

    function open(field) {
        owner = field
        const item = state(field)
        dialog.querySelector('.prism-library-target').textContent = item.title || (social ? '页脚社交图标' : '未命名菜单项')
        summary(dialog, item, fieldStyle(field))
        browse(social ? (item.code ? icons[item.code][2] : '社交平台') : '')
        // Don't open a software keyboard over the grid on touch screens.
        search.autofocus = !matchMedia('(pointer: coarse)').matches
        dialog.showModal()
        nav.scrollLeft = nav.scrollTop = 0
        if (category) nav.querySelector('[aria-pressed=true]').scrollIntoView({block:'nearest',inline:'nearest'})
        const active = grid.querySelector('[aria-pressed=true]')
        if (active) {
            grid.firstChild.tabIndex = -1
            active.tabIndex = 0
            active.scrollIntoView({block:'nearest'})
        }
    }

    const groups = new Map([['', keys.length]])
    for (const [, , group] of Object.values(icons)) groups.set(group, (groups.get(group) || 0) + 1)
    for (const [group, count] of groups) {
        const button = document.createElement('button')
        button.type = 'button'
        button.dataset.category = group
        const number = document.createElement('span')
        number.textContent = count
        button.append(group || '全部图标', number)
        button.onclick = () => browse(group)
        nav.append(button)
    }
    search.addEventListener('input', results)
    search.addEventListener('keydown', event => {
        if (event.isComposing || !grid.firstChild) return
        if (event.key === 'ArrowDown' || event.key === 'Enter') {
            event.preventDefault()
            if (event.key === 'Enter' && grid.childElementCount === 1) grid.firstChild.click()
            else grid.querySelector('[tabindex="0"]').focus()
        }
    })
    grid.addEventListener('keydown', event => {
        if (!event.key.startsWith('Arrow')) return
        const columns = getComputedStyle(grid).gridTemplateColumns.split(' ').length
        const step = {ArrowUp:-columns, ArrowDown:columns, ArrowLeft:-1, ArrowRight:1}
        const buttons = [...grid.children]
        const target = buttons[buttons.indexOf(event.target) + step[event.key]]
        event.preventDefault()
        if (target) {
            event.target.tabIndex = -1
            target.tabIndex = 0
            target.focus()
        }
    })
    grid.addEventListener('click', event => {
        const button = event.target.closest('button[data-icon]')
        if (button) choose(owner, button.dataset.icon)
    })
    reset.onclick = () => choose(owner, '')
    empty.querySelector('button').onclick = () => {browse(''); search.focus()}
    dialog.querySelector('.prism-library-close').onclick = () => dialog.close()
    dialog.addEventListener('close', () => {
        grid.replaceChildren()
        owner = null
    })

    if (term) {
        term.querySelector('[data-library]').onclick = () => open(term)
        return
    }

    const hex = value => value.length === 4 ? value.replace(/[^#]/g, digit => digit + digit) : value
    const svg = name => document.createElementNS('http://www.w3.org/2000/svg', name)
    const defs = svg('svg')
    defs.setAttribute('width', '0')
    defs.setAttribute('height', '0')
    defs.style.position = 'absolute'
    defs.setAttribute('aria-hidden', 'true')
    form.append(defs)

    // Match prism_print_icon_filter, including the highlights in glass artwork.
    const rgbValues = color => hex(color).slice(1).match(/../g).map(v => parseInt(v, 16))
    const isDark = ([r, g, b]) => 299 * r + 587 * g + 114 * b < 142000

    function tint(color) {
        const id = 'xf-preview-' + color.slice(1)
        if (!defs.querySelector('#' + id)) {
            const filter = svg('filter')
            filter.id = id
            filter.setAttribute('color-interpolation-filters', 'sRGB')
            const transfer = svg('feComponentTransfer')
            const rgb = rgbValues(color)
            const dark = isDark(rgb)
            rgb.forEach((channel, index) => {
                const node = svg('feFunc' + 'RGB'[index])
                const v = channel / 255
                const stops = [dark ? 0 : 1]
                for (let i = 0; i <= 7; i++) stops.push(v + ((dark ? 1 : 0) - v) * i / 7)
                node.setAttribute('type', 'table')
                node.setAttribute('tableValues', stops.join(' '))
                transfer.append(node)
            })
            filter.append(transfer)
            defs.append(filter)
        }
        return 'url("#' + id + '")'
    }

    function settings(container, base) {
        const look = {...base}
        for (const input of container.querySelectorAll('[data-look]')) {
            if (input.type === 'radio' && !input.checked) continue
            const key = input.dataset.look
            if (input.value && input.validity.valid) {
                look[key] = input.value === '透明' ? 'transparent' : input.value
            }
            if (input.type === 'text') {
                const picker = input.previousElementSibling
                const empty = look[key] === 'transparent'
                picker.classList.toggle('is-transparent', empty)
                picker.value = empty ? '#ffffff' : hex(look[key])
            }
        }
        return look
    }

    function preview() {
        const base = settings(defaults, {color:'#202020', size:19, background:'transparent'})
        const items = []
        const codes = social ? ['xf-github', 'xf-mail', 'xf-wechat'] :
            ['xf-home','xf-posts','xf-camera','xf-archive','xf-links','xf-comment','xf-rss','xf-search']
        for (const row of editor.children) {
            const field = row.querySelector('.prism-icon-field')
            if (!field) continue
            const look = settings(row, base)
            const changed = [...row.querySelectorAll('[data-look]')].some(el => el.value)
            row.querySelector('.prism-social-override summary span').textContent = changed ? '已自定义' : ''
            const item = state(field)
            if (item.code || item.art) items.push([item.code, look, item.art, item.title])
        }
        samples.previousElementSibling.textContent = items.length ? '图标预览' : '示例图标'
        if (!items.length) {
            for (const code of codes) items.push([code, base])
        }
        defs.replaceChildren()
        const icons = items.map(([code, look, custom, title], index) => {
            const tile = document.createElement('span')
            const size = Number(look.size)
            tile.style.width = (social ? Math.max(44, size + 16) : size) + 'px'
            tile.style.backgroundColor = look.background
            const brighten = look.color === '#202020' && look.background !== 'transparent' && isDark(rgbValues(look.background))
            const color = brighten ? '#dfdfdf' : hex(look.color)
            if (custom) {
                tile.setAttribute('role','img')
                tile.setAttribute('aria-label', title || '自定义图标')
                tile.style.color = color
                tile.style.fontSize = size + 'px'
                tile.append(custom.cloneNode(true))
            } else {
                const [label] = prismMenuIcons.icons[code]
                const img = new Image(size, size)
                img.alt = title || label
                prismPickerImage(img, code, previewStyle(look.style, index === 0))
                img.style.filter = tint(color)
                tile.append(img)
            }
            if (social) tile.title = title || prismMenuIcons.icons[code]?.[0] || '自定义图标'
            return tile
        })
        samples.replaceChildren(...icons)
    }

    form.addEventListener('click', event => {
        const button = event.target
        if (button.matches('[data-transparent]')) {
            button.previousElementSibling.value = '透明'
            button.previousElementSibling.dispatchEvent(new Event('input', {bubbles:true}))
            button.previousElementSibling.dispatchEvent(new Event('change', {bubbles:true}))
        } else if (button.matches('[data-inherit]')) {
            const group = button.closest('.prism-social-settings')
            group.querySelectorAll('[data-look]').forEach(el => { el.value = '' })
            group.querySelector('select').dispatchEvent(new Event('change', {bubbles:true}))
        }
    })
    form.addEventListener('input', event => {
        const field = event.target
        if (field.matches('.prism-social-color input[type=color]')) field.nextElementSibling.value = field.value
        if (field.matches('[data-look],.prism-social-color input[type=color],.prism-social-custom textarea,.prism-social-row>label:first-of-type input,.edit-menu-item-classes,.edit-menu-item-title')) preview()
    })
    form.addEventListener('change', event => {
        // Textarea input already updated the preview. Rebuilding it on blur can move the next click in WebKit.
        if (event.target.matches('[data-look],.edit-menu-item-classes')) preview()
        if (event.target.matches('[data-look=style]')) {
            editor.querySelectorAll(social ? '.prism-icon-field' : '.menu-item-edit-active .prism-icon-field').forEach(refresh)
        }
    })
    preview()
    if (site) return
    editor.addEventListener('prism:icons', preview)
    editor.addEventListener('click', event => {
        const button = event.target.closest('.prism-icon-open,.prism-icon-reset,.prism-icon-quick button')
        if (!button) return
        const field = button.closest('.prism-icon-field')
        if (button.classList.contains('prism-icon-open')) open(field)
        else choose(field, button.dataset.icon || '')
    })
    if (social) {
        social.querySelectorAll('.prism-icon-field').forEach(refresh)
        social.addEventListener('input', event => {
            if (event.target.matches('textarea')) refresh(event.target.closest('.prism-social-row').querySelector('.prism-icon-field'))
        })
        return
    }
    menu.addEventListener('input', event => {
        if (!event.target.matches('.edit-menu-item-classes,.edit-menu-item-title')) return
        const field = event.target.closest('.menu-item-settings')?.querySelector('.prism-icon-field')
        if (field) refresh(field)
    })
    // WordPress toggles this class when an item opens, even below the fold.
    menu.addEventListener('click', event => {
        if (event.target.closest('.item-cancel')) requestAnimationFrame(preview)
    })
    const active = '.menu-item-edit-active'
    const initialize = item => {
        const field = item.querySelector('.prism-icon-field')
        if (field) refresh(field)
    }
    menu.querySelectorAll(active).forEach(initialize)
    new MutationObserver(() => {
        preview()
        // Dragging or removing an item may change which open item is first.
        menu.querySelectorAll(active).forEach(initialize)
    }).observe(menu, {childList:true})
    new MutationObserver(records => {
        for (const record of records) {
            if (record.type === 'attributes' && record.target.matches(active)) initialize(record.target)
            for (const node of record.addedNodes) {
                if (node.nodeType === 1 && node.matches(active)) initialize(node)
            }
        }
    }).observe(menu, {childList:true, subtree:true, attributeFilter:['class']})
})
