(() => {
    const field = document.getElementById('prism-category-field')
    if (!field) return
    const code = field.querySelector('textarea')
    const preview = field.querySelector('img')
    const clear = field.querySelector('[data-clear]')
    const error = field.querySelector('[data-error]')

    // Never insert pasted markup into the admin DOM. SVG previews are isolated images.
    function iconSource(value) {
        if (!/^<svg\s[^>]*>[\s\S]*<\/svg>$/i.test(value) || new Blob([value]).size > 24000 ||
            /[&\\]|url\s*\(|\son\w+\s*=|<(?:script|foreignObject|image|use|animate|style)\b/i.test(value)) return ''
        const svg = new DOMParser().parseFromString(value, 'image/svg+xml').documentElement
        if (svg.localName !== 'svg' || svg.querySelector('parsererror') ||
            !svg.querySelector('path,circle,ellipse,line,rect,polygon,polyline')) return ''
        if (!svg.hasAttribute('xmlns')) svg.setAttribute('xmlns', 'http://www.w3.org/2000/svg')
        return 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svg.outerHTML)
    }
    function draw() {
        const value = code.value.trim()
        const preset = Object.hasOwn(prismMenuIcons.icons, value)
        const url = !preset && value && iconSource(value)
        clear.disabled = !value
        preview.hidden = !preset && !url
        preview.removeAttribute('src')
        prismPickerImage(preview, preset ? value : '', 'line')
        if (url) preview.src = url
        error.hidden = !value || preset || !!url
        code.setCustomValidity(error.hidden ? '' : error.textContent)
    }
    code.addEventListener('input', draw)
    function clearIcon() {
        code.value = ''
        draw()
    }
    clear.onclick = clearIcon
    draw()

    function mediaField(container) {
        const input = container.querySelector('input[type=hidden]')
        const address = container.querySelector('input[type=url]')
        const image = container.querySelector('img')
        const status = container.querySelector('[data-image-status]')
        const remove = container.querySelector('[data-remove]')
        const choose = container.querySelector('[data-choose]')
        const size = input.name === 'prism_banner' ? 'medium' : 'thumbnail'
        let timer

        function message(text) {
            status.hidden = !text
            status.textContent = text
        }
        function show(url, detail = '') {
            clearTimeout(timer)
            message(detail)
            remove.disabled = !address.value && !Number(input.value)
            image.hidden = !url
            if (url) image.src = url
            else image.removeAttribute('src')
        }
        function failed() {
            if (!image.hasAttribute('src')) return
            image.hidden = true
            message('无法预览图片，请检查网址或重新选择图片。')
        }
        image.addEventListener('error', failed)
        if (image.complete && !image.naturalWidth) failed()
        address.addEventListener('input', () => {
            input.value = '0'
            show('')
            if (!address.value) return
            if (!address.validity.valid) return message('请输入完整的 HTTP 或 HTTPS 图片网址。')
            timer = setTimeout(() => show(address.value), 350)
        })
        function update(item) {
            input.value = item?.id || '0'
            address.value = item?.url || ''
            const format = item?.subtype === 'webp' ? 'WebP' : item?.subtype?.toUpperCase()
            const dimensions = item?.width && item.height ? item.width + ' × ' + item.height : ''
            const detail = [format, dimensions, item?.filesizeHumanReadable].filter(Boolean).join(' · ')
            show(item?.sizes?.[size]?.url || item?.url, detail)
        }
        choose.onclick = () => {
            const picker = wp.media({title:choose.textContent,button:{text:'使用这张图片'},library:{type:'image'},multiple:false})
            // Only this picker should apply the category-specific size limit.
            if (picker.uploader) {
                const params = picker.uploader.options.uploader.params
                params.prism_category_image = input.name
                params.prism_category_nonce = field.closest('form').elements.prism_category_nonce.value
            }
            picker.on('select', () => update(picker.state().get('selection').first().toJSON()))
            picker.open()
        }
        remove.onclick = () => update(null)
        return () => update(null)
    }
    const resets = [...document.querySelectorAll('.prism-category-media')].map(mediaField)
    // WordPress adds categories via AJAX and reuses the form for the next term.
    const form = field.closest('#addtag')
    if (!form) return
    form.querySelector('[type=submit]').addEventListener('click', event => {
        if (!code.reportValidity() || [...form.querySelectorAll('.prism-category-media input[type=url]')].some(el => !el.reportValidity())) {
            event.preventDefault()
            event.stopImmediatePropagation()
        }
    }, true)
    jQuery(document).on('ajaxSend', (_event, xhr, request) => {
        const params = new URLSearchParams(request.data)
        if (params.get('action') !== 'add-tag' || params.get('taxonomy') !== 'category') return
        const finish = window.prismSubmit?.(form.querySelector('[type=submit]'))
        xhr.always(() => {
            const xml = xhr.responseXML
            const ok = xhr.status===200 && !!xml?.querySelector('term_id') && !xml.querySelector('wp_error')
            finish?.(ok,'已添加')
            if (ok) {
                clearIcon()
                resets.forEach(reset => reset())
            }
        })
    })
})()
