// Only group whole image blocks. Keep captions and links attached to their images.
const optOut = '.single-image,.image-row,.image-group,.wp-block-gallery,.alignleft,.alignright,.alignwide,.alignfull,.is-resized,.wp-lightbox-container,[data-wp-interactive],[data-no-layout]'
const skip = '.emoji,.wp-smiley,.avatar,.prism-icon,button,video,iframe,svg,canvas,input'
function media(node){
    if(!node.matches('img,picture,a') || node.matches(optOut) || node.textContent.trim())return false
    const img=node.matches('img')?node:node.querySelector('img')
    if(!img || img.matches(skip+','+optOut) || node.querySelector(skip+','+optOut))return false
    if(node.matches('a') && (node.childElementCount!==1 || !node.firstElementChild.matches('img,picture')))return false
    return !['width','height'].some(attr=>Number(img.getAttribute(attr))>0 && Number(img.getAttribute(attr))<=48)
}

function items(block){
    if(block.nodeType!==1 || block.matches(optOut))return []
    if(media(block))return [block]
    if(!block.matches('p,figure') || block.querySelector(skip+','+optOut))return []
    const images=[]
    for(const child of block.childNodes){
        if(ignorable(child) || child.nodeName==='BR')continue
        if(child.nodeName==='FIGCAPTION' && block.matches('figure'))continue
        if(child.nodeType!==1 || !media(child))return []
        images.push(child)
    }
    if(images.length===1)return [block]
    // Split plain Classic Editor paragraphs only. Preserve styled and anchored blocks.
    return block.matches('p') && !block.attributes.length ? images : []
}

function ignorable(node){
    return node.nodeType===8 || (node.nodeType===3 && !node.textContent.trim())
}

// Balance long runs across rows. Five makes 3+2, seven makes 4+3, ten makes 4+3+3.
function group(container){
    let blocks=[], photos=[]
    function flush(){
        if(photos.length>1){
            const rows=photos.length>=6 && photos.length%3===0 ? photos.length/3 : Math.ceil(photos.length/4)
            const fragment=document.createDocumentFragment()
            const next=blocks.at(-1).nextSibling
            for(let left=rows;left;left--){
                const row=document.createElement('div')
                const count=Math.ceil(photos.length/left)
                row.className='image-row auto-row '+['','','two','three','four'][count]
                row.append(...photos.splice(0,count))
                fragment.append(row)
            }
            for(const block of blocks)if(block.parentNode===container)block.remove()
            container.insertBefore(fragment,next)
        }
        blocks=[]
        photos=[]
    }
    for(const block of [...container.childNodes]){
        if(ignorable(block))continue
        const batch=items(block)
        if(!batch.length){flush();continue}
        blocks.push(block)
        photos.push(...batch)
    }
    flush()
}

// Some migrated articles store a caption as a plain paragraph repeating the alt.
// Only join an exact match, never infer a caption from arbitrary short prose.
function captions(container){
    for(const p of container.querySelectorAll(':scope > p')){
        if(p.childElementCount!==1 || p.firstElementChild.tagName!=='IMG')continue
        const label=p.nextElementSibling
        if(p.attributes.length || !label?.matches('p') || label.attributes.length || label.children.length)continue
        const text=label.textContent.trim()
        if(!text || text.length>48 || text!==p.firstElementChild.alt.trim() || !items(p).length)continue
        const figure=document.createElement('figure')
        const caption=document.createElement('figcaption')
        p.before(figure)
        caption.append(...label.childNodes)
        figure.append(p.firstElementChild,caption)
        p.remove()
        label.remove()
    }
}

// Let each photo keep its full frame. Proportional tracks give a row one height.
// If an image fails, or a row wraps, the equal-width CSS grid remains usable.
function balance(row){
    const count=row.matches('.two,.lared-grid-2')?2:row.matches('.three,.lared-grid-3')?3:4
    const cells=[...row.children].filter(el=>el.tagName!=='BR')
    if(cells.length!==count)return
    const photos=cells.map(el=>el.matches('img')?el:el.querySelector('img'))
    if(photos.some(img=>!img))return
    function size(){
        const ratios=photos.map(img=>img.naturalWidth/img.naturalHeight)
        if(!ratios.every(n=>Number.isFinite(n) && n>0))return
        if(Math.max(...ratios)>Math.min(...ratios)*3)return
        row.style.setProperty('--photo-tracks',ratios.map(n=>'minmax(0,'+n.toFixed(4)+'fr)').join(' '))
    }
    for(const img of photos)if(!img.complete)img.addEventListener('load',size,{once:true})
    size()
}

export function arrangeArticlePhotos(body){
    if(body.matches('[data-no-layout]'))return
    for(const container of [body,...body.querySelectorAll(':scope > article.post-content:not([data-no-layout])')]){
        captions(container)
        group(container)
    }
    for(const row of body.querySelectorAll('.image-row:is(.two,.three,.four),.lared-grid-2,.lared-grid-3,.lared-grid-4'))balance(row)
}
