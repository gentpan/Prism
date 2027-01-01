import {toast} from './toast'

;(() => {
    const cell = '.archive-day[data-day]'
    const $ = (selector, root = document) => root.querySelector(selector)
    let clock, pending
    async function selectPeriod(menu, link) {
        const card = menu.closest('.archive-activity')
        const grid = $('.archive-window', card)
        pending?.abort()
        grid.removeAttribute('aria-busy')
        if (link.dataset.period === grid.dataset.period) return
        const request = new URL(link.href)
        request.searchParams.set('prism_calendar', '1')
        const controller = pending = new AbortController()
        const timeout = setTimeout(() => controller.abort('timeout'), 12000)
        grid.setAttribute('aria-busy', 'true')
        try {
            const response = await fetch(request, {mode: 'same-origin', signal: controller.signal})
            if (!response.ok) throw Error()
            const doc = new DOMParser().parseFromString(await response.text(), 'text/html')
            if (controller.signal.aborted || !grid.isConnected) return
            const next = $('.archive-window', doc)
            if (next?.dataset.period !== link.dataset.period || !$('.archive-map', next)) throw Error()
            grid.replaceWith(next)
            $('.archive-total', card).textContent = next.dataset.summary
            $('summary', menu).textContent = link.textContent
            $('a[aria-current]', menu)?.removeAttribute('aria-current')
            link.setAttribute('aria-current', 'true')
        } catch {
            if (grid.isConnected && (!controller.signal.aborted || controller.signal.reason === 'timeout')) {
                toast.error('发文日历加载失败，请重试。')
            }
        } finally {
            clearTimeout(timeout)
            if (pending === controller) {
                pending = null
                grid.removeAttribute('aria-busy')
            }
        }
    }
    function init() {
        pending?.abort()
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
    document.addEventListener('click', event => {
        const menu = $('.archive-periods[open]')
        if (menu && !event.target.closest('.archive-periods summary')) {
            menu.open = false
            const link = event.target.closest('.archive-periods a[data-period]')
            if (link && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) {
                event.preventDefault()
                $('summary', menu).focus({preventScroll: true})
                selectPeriod(menu, link)
            }
        }
        const day = event.target.closest('a.archive-day')
        if (!day?.hash || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return
        const post = document.getElementById(day.hash.slice(1))
        if (!post) return
        event.preventDefault()
        post.focus({preventScroll: true})
        post.scrollIntoView()
    })
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            const menu = $('.archive-periods[open]')
            if (menu) {
                menu.open = false
                $('summary', menu).focus({preventScroll: true})
                event.preventDefault()
                return
            }
        }
        if (!event.target.matches(cell)) return
        const map = event.target.closest('.archive-map')
        if (event.target.matches('a') && event.key === ' ') {
            event.preventDefault()
            event.target.click()
            return
        }
        const buttons = [...map.querySelectorAll(cell)]
        const i = buttons.indexOf(event.target)
        const next = {ArrowLeft:i-7,ArrowRight:i+7,ArrowUp:i-1,ArrowDown:i+1,End:buttons.length-1,Home:0}[event.key]
        if (next === undefined) return
        event.preventDefault()
        buttons[next]?.focus()
    })
    document.addEventListener('prism:loaded', init)
    init()
})()
