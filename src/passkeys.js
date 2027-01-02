// WebAuthn options use base64url. POST binary values as standard base64.
const decode = value => Uint8Array.from(atob(value.replace(/-/g, '+').replace(/_/g, '/')), c => c.charCodeAt(0))
const encode = value => btoa(String.fromCharCode(...new Uint8Array(value)))
const supported = window.isSecureContext && window.PublicKeyCredential && navigator.credentials
const login = document.querySelector('#prism-key-login')
const panel = document.querySelector('#prism-passkeys')
const add = panel?.querySelector('#prism-add-key')
const status = (panel || login?.parentElement)?.querySelector('[role=status]')

async function request(fields) {
    const response = await fetch(prismKeys.url, {
        method:'POST', mode:'same-origin', credentials:'same-origin', cache:'no-store',
        body:new URLSearchParams({action:panel ? 'prism_manage_keys' : 'prism_key_options', nonce:prismKeys.nonce, ...fields})
    })
    const result = await response.json()
    if (!result.success) throw new Error(result.data || '请刷新页面后重试。')
    return result.data
}

async function perform(button, task) {
    const buttons = panel ? [...panel.querySelectorAll('button')] : [button]
    buttons.forEach(b => { b.disabled = true })
    status.textContent = '正在验证…'
    try {
        await task()
    } catch (error) {
        status.textContent = error.name === 'NotAllowedError' || error.name === 'AbortError'
            ? '已取消或超时，请重试。'
            : error.name === 'InvalidStateError' ? '此设备已添加过通行密钥。'
            : error.name === 'Error' ? error.message : '暂时无法使用通行密钥，请稍后重试。'
    } finally {
        buttons.forEach(b => { b.disabled = b === add && !supported })
    }
}

if (login && supported) {
    login.parentElement.hidden = false
    login.onclick = () => perform(login, async () => {
        const publicKey = await request({})
        publicKey.challenge = decode(publicKey.challenge)
        const {rawId, response} = await navigator.credentials.get({publicKey})
        // Prism enrolls a 32-byte user handle. A previous login provider can
        // still appear in the same site's system picker. Let the user reselect
        // without losing the login form. WordPress verifies every submission.
        if (response.userHandle?.byteLength !== 32) {
            throw new Error('这把通行密钥与当前登录方式不匹配。请改选在本站「主题设置」中添加的密钥，或使用密码登录。')
        }
        const fields = {prism_assertion:'1', rawId:encode(rawId)}
        for (const key of ['clientDataJSON','authenticatorData','signature','userHandle']) fields[key] = encode(response[key])
        // Keep the original hidden WordPress/plugin fields. Never send autofilled passwords here.
        const form = login.form
        for (const [name,value] of Object.entries(fields)) {
            const input = document.createElement('input')
            Object.assign(input,{type:'hidden',name,value})
            form.append(input)
        }
        form.elements.log.disabled = form.elements.pwd.disabled = true
        try { HTMLFormElement.prototype.submit.call(form) }
        finally {
            form.elements.log.disabled = form.elements.pwd.disabled = false
            for (const name of Object.keys(fields)) form.elements[name].remove()
        }
    })
}

if (panel) {
    const password = panel.querySelector('#prism-key-password')
    const label = panel.querySelector('#prism-key-label')
    if (!supported) {
        add.disabled = true
        status.textContent = '此浏览器无法创建通行密钥。'
    }
    panel.addEventListener('click', event => {
        const button = event.target.closest('button')
        if (!button || button.disabled) return
        if (!password.value) {
            status.textContent = '请先输入当前密码。'
            password.focus()
            return
        }
        const key = button.dataset.removeKey
        if (key && !confirm('移除这把通行密钥后，它将无法再登录本站。确认移除？')) return
        perform(button, async () => {
            const result = request({op:key ? 'remove' : 'begin', password:password.value, key:key || ''})
            password.value = ''
            const publicKey = await result
            if (key) {
                button.closest('tr').remove()
                status.textContent = '已移除通行密钥。'
                return
            }
            publicKey.challenge = decode(publicKey.challenge)
            publicKey.user.id = decode(publicKey.user.id)
            for (const item of publicKey.excludeCredentials) item.id = decode(item.id)
            const {rawId,response} = await navigator.credentials.create({publicKey})
            const record = await request({op:'finish', label:label.value, rawId:encode(rawId),
                clientDataJSON:encode(response.clientDataJSON), attestationObject:encode(response.attestationObject)})
            const row = document.createElement('tr')
            const title = document.createElement('th')
            title.scope = 'row'
            title.textContent = record.label
            const cell = document.createElement('td')
            const remove = document.createElement('button')
            Object.assign(remove, {type:'button', className:'button', textContent:'移除'})
            remove.dataset.removeKey = record.key
            cell.append('添加于 ' + record.created + ' · 尚未使用 ', remove)
            row.append(title,cell)
            panel.querySelector('tbody').append(row)
            label.value = ''
            status.textContent = '通行密钥已添加，下次可直接登录。'
        })
    })
}
