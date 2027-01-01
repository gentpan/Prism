(() => {
    const list = document.getElementById('prism-social-list')
    const add = document.getElementById('prism-social-add')
    const template = document.getElementById('prism-social-template')
    add.addEventListener('click', () => {
        const last = list.lastElementChild
        if (!last || [...last.querySelectorAll('input[name],textarea,select')].some(el => el.value.trim())) {
            list.append(template.content.cloneNode(true))
        }
        const button = list.lastElementChild.querySelector('.prism-icon-open')
        preview()
        button.focus()
        button.click()
    })
    list.addEventListener('click', event => {
        const button = event.target.closest('[data-move]')
        if (!button) return
        const row = button.closest('.prism-social-row')
        const move = button.dataset.move
        if (move === 'remove') {
            const next = row.nextElementSibling || row.previousElementSibling
            row.remove()
            preview()
            ;(next?.querySelector('input') || add).focus()
            return
        }
        if (move === 'up') row.previousElementSibling?.before(row)
        if (move === 'down') row.nextElementSibling?.after(row)
        preview()
        if (button.disabled) row.querySelector('[data-move]:enabled').focus()
        else button.focus()
    })

    const counter = document.getElementById('prism-social-count')
    function countRows() {
        const count = [...list.children].filter(row =>
            [...row.querySelectorAll(':scope > label input,textarea')].some(field => field.value.trim())).length
        const label = count + ' 项'
        if (counter.textContent !== label) counter.textContent = label
    }
    list.addEventListener('input', countRows)
    list.addEventListener('change', countRows)

    function preview() {
        countRows()
        for (const row of list.children) {
            row.querySelector('[data-move=up]').disabled = !row.previousElementSibling
            row.querySelector('[data-move=down]').disabled = !row.nextElementSibling
        }
        list.dispatchEvent(new Event('prism:icons'))
    }
    preview()
})()
