import {createGlass} from './login-glass.js'

// The admin icon picker shares this lens engine with the login screen.
const pickerLens = document.querySelector('#prism-icon-library .prism-library-close span')
if (pickerLens && window.ResizeObserver) {
    createGlass(pickerLens, {fit:true,clip:true,radius:20,cornerK:1.35,refraction:5,
        bezel:.32,chroma:.1,specular:.68,specularWidth:1.5})
}

if (document.body.classList.contains('prism-screen')) initLogin()

function initLogin() {
    const screen = document.body
    const card = document.querySelector('#login')
    const lens = card?.querySelector('.prism-lens')
    const form = card?.querySelector('#loginform')
    const brand = card?.querySelector('h1 img')
    if (brand) {
        const fallback = () => brand.remove()
        brand.addEventListener('error', fallback)
        if (brand.complete && !brand.naturalWidth) fallback()
    }
    if (form) {
        const lost = card.querySelector('#nav .wp-login-lost-password')
        const remember = form.querySelector('.forgetmenot')
        if (remember && lost && !card.querySelector('#nav #register, #nav a:not(.wp-login-lost-password)')) {
            remember.append(lost)
            card.querySelector('#nav').remove()
        }
        const passkey = form.querySelector('.prism-key-login')
        if (passkey) form.append(passkey)
    }
    const back = card?.querySelector('#backtoblog')
    if (back) screen.prepend(back)
    const language = document.querySelector('#language-switcher-locales')
    if (language) {
        language.addEventListener('change', () => language.form.requestSubmit())
        language.form.classList.add('prism-auto')
    }

    if (lens && window.ResizeObserver) {
        // A card-sized filter samples the same portion of the scene as the body.
        const scene = document.createElement('div')
        lens.append(scene)
        function align() {
            const stage = screen.getBoundingClientRect()
            const box = lens.getBoundingClientRect()
            Object.assign(scene.style,{width:stage.width+'px',height:stage.height+'px',
                left:(stage.left-box.left)+'px',top:(stage.top-box.top)+'px'})
        }
        align()
        const observer = new ResizeObserver(align)
        observer.observe(screen)
        observer.observe(card)
        window.addEventListener('resize', align)
        createGlass(lens, {fit:true, radius:54, cornerK:2, refraction:29, bezel:.27, blur:3,
            chroma:.12, specular:.72, specularWidth:2})
        if (!CSS.supports('corner-shape','squircle')) {
            // Continuous corners in browsers without native superellipse support.
            const corners = new ResizeObserver(entries => {
                for (const {target} of entries) {
                    const w = target.offsetWidth, h = target.offsetHeight
                    const r = Math.min(target === card ? 54 : 18,w/2,h/2)
                    const k = r * .091
                    target.style.clipPath = 'path("M'+r+' 0 H'+(w-r)+' C'+(w-k)+' 0 '+w+' '+k+' '+w+' '+r+
                        ' V'+(h-r)+' C'+w+' '+(h-k)+' '+(w-k)+' '+h+' '+(w-r)+' '+h+
                        ' H'+r+' C'+k+' '+h+' 0 '+(h-k)+' 0 '+(h-r)+' V'+r+' C0 '+k+' '+k+' 0 '+r+' 0Z")'
                }
            })
            corners.observe(card)
            card.querySelectorAll('input.input,#wp-submit,#prism-key-login').forEach(node => corners.observe(node))
        }
    }
}
