document.addEventListener('DOMContentLoaded', () => {
    const panel = document.getElementById('prism-webp')
    const heading = document.querySelector('#wpbody-content .wrap .wp-header-end')
    if (!panel || !heading) return
    if (!panel.closest('.prism-settings')) heading.after(panel)
    panel.hidden = false

    const {nonce, last, pending, supported} = prismBulkWebp
    const total = Number(prismBulkWebp.total), retained = Number(prismBulkWebp.retained)
    const start = panel.querySelector('.prism-webp-start')
    const pause = panel.querySelector('.prism-webp-pause')
    const status = panel.querySelector('[role=status]')
    const meter = panel.querySelector('.prism-webp-meter')
    const errors = panel.querySelector('details')
    const refresh = panel.querySelector('a')
    let after = 0, done = 0, skipped = 0, failed = 0, changed = 0
    let removed = 0, bytes = 0, kept = 0, begin = 1
    function report(message) {
        const line = document.createElement('li')
        line.textContent = message
        errors.querySelector('ul').append(line)
        errors.hidden = false
    }
    let stopping = false
    const counts = () => '成功 ' + done + ' 张，跳过 ' + skipped + ' 张，失败 ' + failed + ' 张，更新 ' + changed + ' 条记录，清理 ' + removed + ' 个旧文件' + (bytes ? '（' + (bytes / 1048576).toFixed(2) + ' MB）' : '') + (kept ? '，保留 ' + kept + ' 组' : '')

    if (!supported || (!total && !pending && !retained)) {
        start.disabled = true
        status.textContent = supported ? '暂无需要转换的图片' : '当前服务器不支持 WebP 编码'
        return
    }

    status.textContent = '待检查 ' + total + ' 张' + (pending ? '，有未完成的网址更新或核验' : '') + (retained ? '，待复查 ' + retained + ' 组旧文件' : '')
    pause.onclick = () => {
        stopping = true
        pause.disabled = true
        status.textContent = '当前步骤结束后暂停'
    }
    start.onclick = async () => {
        if (start.disabled) return
        const finish = window.prismSubmit?.(start)
        start.disabled = true
        pause.disabled = false
        pause.hidden = false
        meter.hidden = false
        stopping = false
        status.textContent = '正在检查图片和站内引用…'
        try {
            while (!stopping) {
                const body = new URLSearchParams({action:'prism_bulk_webp', nonce, last, after, begin})
                const response = await fetch(ajaxurl, {method:'POST', body})
                const reply = await response.json()
                if (!response.ok || !reply.success) {
                    status.textContent = typeof reply.data === 'string' ? reply.data : '验证已过期，请刷新页面后继续。'
                    break
                }
                begin = 0
                const item = reply.data
                if (item.done) {
                    meter.firstElementChild.style.width = '100%'
                    status.textContent = '已完成，' + counts()
                    start.textContent = '处理完成'
                    refresh.hidden = false
                    finish?.(!failed && !kept && (done > 0 || !skipped), '处理完成')
                    return
                }
                if (item.id) {
                    after = item.id
                    if (item.converted) done++
                    else {
                        if (item.skip) skipped++
                        else failed++
                        report((item.name || '附件 #' + item.id) + ' · ' + (item.skip || item.error))
                    }
                    meter.firstElementChild.style.width = Math.min(95, 95 * (done + skipped + failed) / total) + '%'
                } else {
                    changed += item.references
                    removed += item.removed || 0
                    bytes += item.bytes || 0
                    kept += item.kept?.length || 0
                    item.kept?.forEach(report)
                }
                status.textContent = (item.id && done + skipped + failed < total ? '正在处理图片，' : item.checking ? '正在核验并清理旧图，' : '正在更新网址，') + counts()
            }
            if (stopping) status.textContent = '已暂停，' + counts()
        } catch {
            status.textContent = '连接中断，点击继续处理。' + counts()
        } finally {
            pause.hidden = true
            if (refresh.hidden) {
                finish?.(false)
                start.textContent = '继续处理'
                start.disabled = false
            }
        }
    }
})
