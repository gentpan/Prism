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
            category: updated && query.get('message')==='3' && form.elements.tag_ID?.value===job.id,
            menu: updated && !document.querySelector('#message.error,#message.notice-error'),
            note: updated && ['1','6','8','9','10'].includes(query.get('message'))
        }
        if (!ok[job.kind]) return
        const button = Array.from(form.querySelectorAll('[type=submit]')).find(el => el.id===job.button)
        if (!button) return
        const label = job.button==='prism-check' ? '已检查' : '已保存'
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
            const id = kind==='category' ? form.elements.tag_ID.value : ''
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

// Shared by the logo, category artwork and page background controls.
function prismPickImage(title, select, uploadParams) {
    const picker = wp.media({title, button:{text:'使用这张图片'}, library:{type:'image'}, multiple:false})
    if (uploadParams && picker.uploader) Object.assign(picker.uploader.options.uploader.params, uploadParams)
    picker.on('select', () => select(picker.state().get('selection').first().toJSON()))
    picker.open()
}

// Observe WordPress uploads. Leave requests, conversion and attachment selection to core.
document.addEventListener('DOMContentLoaded', () => {
    const jobs = new Map()
    let notice, label, percent, timer, completed = 0, failed = 0, finishedBytes = 0
    function render() {
        if (!notice) {
            notice = document.createElement('div')
            notice.className = 'prism-image-upload'
            notice.setAttribute('role', 'status')
            label = document.createElement('span')
            percent = document.createElement('span')
            percent.setAttribute('aria-hidden', 'true')
            notice.append(label, percent)
            document.body.append(notice)
        }
        clearTimeout(timer)
        const count = completed + failed + jobs.size
        if (!jobs.size) {
            notice.dataset.phase = failed ? 'error' : 'success'
            label.textContent = failed ? failed + ' 张图片上传失败' : count + ' 张图片已上传'
            percent.textContent = ''
            timer = setTimeout(() => {
                notice.remove()
                notice = null
            }, failed ? 3200 : 1600)
            completed = failed = finishedBytes = 0
            return
        }
        let loaded = finishedBytes, total = finishedBytes
        for (const job of jobs.values()) {
            if (job.loaded == null || !job.size) {
                total = 0
                break
            }
            loaded += job.loaded
            total += job.size
        }
        const processing = total > 0 && loaded >= total
        notice.dataset.phase = 'pending'
        const message = (processing ? '正在处理' : '正在上传') + '图片'
        const caption = count > 1 ? message + ' ' + (completed + failed) + '/' + count : message
        if (label.textContent !== caption) label.textContent = caption
        percent.textContent = total && loaded && !processing ? Math.floor(100 * loaded / total) + '%' : ''
    }
    function start(key, file, loaded) {
        if (!file || !(file.type?.startsWith('image/') || (!file.type && /\.(jpe?g|png|gif|webp|avif|heic|svg|bmp|ico|tiff?)$/i.test(file.name)))) return
        jobs.set(key, {size:file.size, loaded})
        render()
    }
    function progress(key, loaded) {
        const job = jobs.get(key)
        if (!job) return
        job.loaded = loaded
        render()
    }
    function finish(key, ok) {
        const job = jobs.get(key)
        if (!job) return
        jobs.delete(key)
        if (ok) {
            completed++
            finishedBytes += job.size || 0
        } else failed++
        render()
    }

    // Media grid, selection dialogs, featured images and the Customizer.
    const queue = window.wp?.Uploader?.queue
    queue?.on('add', item => {
        if (item.get('uploading')) start(item, item.get('file'), 0)
    })
    queue?.on('change:loaded', (item, loaded) => {
        if (loaded != null) progress(item, loaded)
    })
    queue?.on('change:uploading remove', item => finish(item, !!item.id && !item.get('uploading')))
    queue?.on('reset', (_, options) => {
        for (const item of options.previousModels) finish(item, !!item.id && !item.get('uploading'))
    })

    // The Add Media screen uses its own Plupload instance initialized on jQuery ready.
    if (window.wpUploaderInit && window.jQuery) jQuery(() => {
        const uploader = window.uploader
        if (!uploader?.bind) return
        uploader.bind('FilesAdded', (_, files) => {
            for (const file of files) if (uploader.getFile(file.id)) start(file, file, 0)
        })
        uploader.bind('UploadProgress', (_, file) => progress(file, file.loaded))
        uploader.bind('FileUploaded', (_, file, response) => {
            finish(file, /^([1-9]\d*|<pre>[1-9]\d*<\/pre>)$/.test(response.response.trim()))
        })
        uploader.bind('Error', (_, error) => finish(error.file, false))
        uploader.bind('FilesRemoved', (_, files) => files.forEach(file => finish(file, false)))
    })

    // The block editor uses Fetch, which reports completion but no byte counts.
    window.wp?.apiFetch?.use((options, next) => {
        const route = options.path || options.url || ''
        if (options.method !== 'POST' || !/\/wp\/v2\/media\/?(?:\?|$)/.test(route)) return next(options)
        const file = options.body?.get?.('file')
        if (!file) return next(options)
        start(options, file)
        return next(options).then(result => {
            finish(options, !!result?.id || result?.ok === true)
            return result
        }, error => {
            finish(options, false)
            throw error
        })
    })

    // The basic HTML uploader navigates away with the form.
    document.querySelector('#file-form.media-upload-form')?.addEventListener('submit', event => {
        const file = event.target.elements['async-upload']?.files?.[0]
        if (file && !event.defaultPrevented) start(file, file)
    })
    window.addEventListener('pagehide', () => {
        clearTimeout(timer)
        jobs.clear()
        completed = failed = finishedBytes = 0
        notice?.remove()
        notice = null
    })
})
