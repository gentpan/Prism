;(() => {
    let active, popup, timer, fixed = false, ignoreFocus = false
    const cell = '.ac-grid [data-day]'
    const $ = (selector, root = document) => root.querySelector(selector)
    function close(restore = false) {
        clearTimeout(timer)
        if (!active) return
        active.removeAttribute('aria-expanded')
        if (restore) {
            ignoreFocus = true
            active.focus({preventScroll: true})
            ignoreFocus = false
        }
        popup.remove()
        active = popup = null
        fixed = false
    }
    function place() {
        if (!active) return
        const box = active.getBoundingClientRect()
        const space = innerWidth <= 920 ? 85 : 12
        const w = popup.offsetWidth, h = popup.offsetHeight
        const x = Math.min(Math.max(10, box.left + (box.width - w) / 2), innerWidth - w - 10)
        const above = box.top > h + 15 || box.bottom + h + space + 8 > innerHeight
        const y = above ? box.top - h - 7 : box.bottom + 7
        popup.style.left = x + 'px'
        popup.style.top = Math.max(8, Math.min(innerHeight - h - space, y)) + 'px'
    }
    function show(button, pin) {
        clearTimeout(timer)
        if (active === button) {
            fixed ||= pin
            return
        }
        close()
        const data = $('#ac-data')?.content
        if (!data) return
        active = button
        fixed = pin
        popup = $('.ac-popup', data).cloneNode(true)
        const key = active.dataset.day
        const date = new Date(key + 'T12:00:00')
        $('strong', popup).textContent = date.toLocaleDateString('zh-CN', {
            year:'numeric', month:'long', day:'numeric', weekday:'short'
        })
        const rows = $('.ac-records', popup)
        const content = $('[data-events="' + key + '"]', data)
        if (content) rows.append(content.cloneNode(true))
        else rows.textContent = '这一天没有发布文章或说说。'
        $('.ac-day-count', popup).textContent = active.getAttribute('aria-label').split('，').slice(1).join('　')
        $('header button', popup).onclick = () => close(true)
        active.setAttribute('aria-expanded', 'true')
        $('#prism-content').append(popup)
        place()
    }
    let clock
    function init() {
        close()
        clearInterval(clock)
        const time = $('.ac-time time')
        if (!time) return
        const published = Date.parse(time.dateTime)
        if (!Number.isFinite(published)) return
        function refresh() {
            const minutes = Math.floor((Date.now()-published)/60000)
            time.textContent = minutes<1 ? '刚刚' : minutes<60 ? minutes+' 分钟前' :
                minutes<1440 ? Math.floor(minutes/60)+' 小时前' : Math.floor(minutes/1440)+' 天前'
        }
        refresh()
        clock = setInterval(refresh,60000)
    }
    document.addEventListener('pointerover', event => {
        if (event.pointerType === 'touch' || fixed) return
        if (popup?.contains(event.target)) return clearTimeout(timer)
        const button = event.target.closest(cell)
        if (button) show(button, false)
    })
    document.addEventListener('pointerout', event => {
        if (fixed || !active || event.pointerType === 'touch') return
        if (event.target === active || popup.contains(event.target)) {
            if (popup.contains(event.relatedTarget) || event.relatedTarget === active) return
            clearTimeout(timer)
            timer = setTimeout(close, 240)
        }
    })
    document.addEventListener('pointerdown', event => {
        if (active && !popup.contains(event.target) && !event.target.closest(cell)) close()
    })
    document.addEventListener('click', event => {
        const button = event.target.closest(cell)
        if (!button) return
        if (button === active && fixed) return close()
        show(button, true)
        if (event.detail === 0) $('header button', popup).focus({preventScroll:true})
    })
    document.addEventListener('focusin', event => {
        if (ignoreFocus || popup?.contains(event.target)) return
        if (event.target.matches(cell)) {
            if (event.target.matches(':focus-visible')) show(event.target, false)
        } else close()
    })
    document.addEventListener('keydown', event => {
        if (active && event.key === 'Escape') {
            event.preventDefault()
            return close(true)
        }
        if (popup?.contains(event.target) && event.key === 'Tab' && !event.shiftKey &&
            event.target === [...popup.querySelectorAll('button,a')].at(-1)) close(true)
        if (!event.target.matches(cell)) return
        const grid = event.target.parentElement
        const buttons = [...grid.children]
        const row = getComputedStyle(grid).gridTemplateColumns.split(' ').length
        const i = buttons.indexOf(event.target)
        const next = {ArrowLeft:i-1,ArrowRight:i+1,ArrowUp:i-row,ArrowDown:i+row,End:buttons.length-1,Home:0}[event.key]
        if (next === undefined) return
        event.preventDefault()
        if (!buttons[next]) return
        event.target.tabIndex = -1
        buttons[next].tabIndex = 0
        buttons[next].focus()
    })
    document.addEventListener('scroll', event => {
        if (popup && !popup.contains(event.target)) close()
    }, true)
    window.addEventListener('resize', place)
    document.addEventListener('prism:loaded', init)
    init()
})()
