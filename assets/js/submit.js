(() => {
    const jobs = new WeakMap()
    const reduced = matchMedia('(prefers-reduced-motion: reduce)')
    function begin(button, started = Date.now()) {
        if (!button) return () => {}
        jobs.get(button)?.()
        // Gutenberg updates its own accessible labels while switching controls.
        const managed = button.classList.contains('components-button')
        const attributes = managed ? [] : ['aria-label','aria-busy'].map(key => [key,button.getAttribute(key)])
        let timer
        function reset() {
            clearTimeout(timer)
            delete button.dataset.prismSubmit
            button.style.removeProperty('--prism-submit-width')
            for (const [key,value] of attributes) {
                if (value === null) button.removeAttribute(key)
                else button.setAttribute(key,value)
            }
            jobs.delete(button)
        }
        jobs.set(button,reset)
        button.style.setProperty('--prism-submit-width',button.offsetWidth+'px')
        button.dataset.prismSubmit = 'pending'
        if (!managed) {
            button.setAttribute('aria-busy','true')
            button.setAttribute('aria-label','提交中')
        }
        return (ok, label = '已保存') => {
            if (jobs.get(button) !== reset) return
            if (!ok) return reset()
            timer = setTimeout(() => {
                button.dataset.prismSubmit = 'success'
                if (!managed) {
                    button.setAttribute('aria-busy','false')
                    button.setAttribute('aria-label',label)
                }
                timer = setTimeout(reset,1600)
            }, reduced.matches ? 0 : Math.max(0,650 - (Date.now() - started)))
        }
    }
    window.prismSubmit = begin

    // Preserve native POST, menu serialization, redirects, and validation. Only
    // replay a result when this tab submitted and WordPress confirmed that action.
    const key = 'prism-submit'
    const forms = {
        settings: '.prism-settings .prism-options-form',
        social: '.prism-social form',
        voice: '.prism-voices .speech-settings',
        generate: '.prism-voices form:not(.speech-settings)',
        category: '#edittag',
        menu: '#update-nav-menu',
        note: 'body.post-type-prism_note form#post'
    }
    function restore() {
        let job
        try {
            job = JSON.parse(sessionStorage.getItem(key))
            sessionStorage.removeItem(key)
        } catch { return }
        if (!job || Date.now()-job.time > 120000 || !Object.hasOwn(forms,job.kind)) return
        const form = document.querySelector(forms[job.kind])
        if (!form) return
        // Core strips message and updated from the address bar during admin boot.
        const arrival = performance.getEntriesByType('navigation')[0]
        const query = new URL(arrival?.name || location.href).searchParams
        const updated = document.querySelector('#message.updated,#message.notice-success')
        const ok = {
            settings: query.get('result')==='saved',
            social: document.querySelector('#setting-error-saved.notice-success'),
            voice: query.get('result')==='saved',
            generate: query.get('result')==='queued',
            category: updated && query.get('message')==='3' && form.elements.tag_ID?.value===job.id,
            menu: updated && !document.querySelector('#message.error,#message.notice-error'),
            note: updated && ['1','6','8','9','10'].includes(query.get('message'))
        }
        if (!ok[job.kind]) return
        const button = Array.from(form.querySelectorAll('[type=submit]')).find(el =>
            job.kind==='generate' ? el.value===job.id : el.id===job.button)
        if (!button) return
        const label = job.kind==='generate' ? '已加入队列' : job.button==='prism-check' ? '已检查' : '已保存'
        begin(button,job.time)(true,label)
        if (button.getBoundingClientRect().bottom > innerHeight) button.scrollIntoView({block:'center'})
    }
    restore()
    for (const [kind,selector] of Object.entries(forms)) {
        const form = document.querySelector(selector)
        if (!form) continue
        form.addEventListener('submit',event => {
            if (event.defaultPrevented) return
            const button = event.submitter || form.querySelector('[type=submit]')
            if (!button || (kind==='note' && !['publish','save-post'].includes(button.id))) return
            if (form.querySelector('[data-prism-submit=pending]')) return event.preventDefault()
            const finish = begin(button)
            const id = kind==='category' ? form.elements.tag_ID.value : kind==='generate' ? button.value : ''
            queueMicrotask(() => {
                if (event.defaultPrevented) return finish(false)
                try { sessionStorage.setItem(key,JSON.stringify({kind,id,button:button.id,time:Date.now()})) } catch {}
            })
        })
    }
    window.addEventListener('pageshow',event => {
        if (event.persisted) document.querySelectorAll('[data-prism-submit]').forEach(el=>jobs.get(el)?.())
    })

    // The Customizer issues a request for explicit saves, separately from autosave.
    if (document.body.classList.contains('wp-customizer') && window.wp?.customize) {
        let finish
        wp.customize.bind('save',()=>{ finish=begin(document.querySelector('#save')) })
        wp.customize.bind('saved',()=>finish?.(true))
        wp.customize.bind('error',()=>finish?.(false))
    }

    // Only the theme's own post type. Leave core article and page editors alone.
    if (document.body.matches('.post-type-prism_note.block-editor-page') && window.wp?.data) {
        let save
        wp.data.subscribe(() => {
            const editor = wp.data.select('core/editor')
            if (!editor?.isSavingPost) return
            if (editor.isSavingPost()) {
                if (save || editor.isAutosavingPost()) return
                const draft = document.activeElement?.matches('.editor-post-save-draft')
                    || ['draft','auto-draft'].includes(editor.getEditedPostAttribute('status'))
                const selector = draft ? '.editor-post-save-draft,.editor-post-saved-state' : '.editor-post-publish-button__button'
                // The publish panel unmounts on confirmation. Follow its replacement
                // in the toolbar after React has committed the next render.
                const started = Date.now()
                let button, finish
                save = ok => requestAnimationFrame(() => {
                    if (!button?.isConnected) {
                        button = document.querySelector(selector)
                        finish = begin(button,started)
                    }
                    if (ok !== undefined) finish(ok)
                })
                save()
            } else if (save) {
                save(editor.didPostSaveRequestSucceed())
                save = null
            }
        }, 'core/editor')
    }
})()
