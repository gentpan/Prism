// Keep captions, linked galleries with custom wrappers and interleaved prose in place.
// Move the original image elements so their alt text, links and full-size targets survive.
function photosIn(block){
    if(block.matches('img:not(.emoji,.wp-smiley,.prism-icon),a.note-photo'))return [block]
    if(!block.matches('p,figure.wp-block-image,figure.wp-block-gallery,a,picture') ||
        block.textContent.trim() || block.querySelector('figcaption,button,video,iframe,svg,[data-wp-interactive]'))return []
    if(block.matches('a,picture'))return block.querySelectorAll('img:not(.emoji,.wp-smiley,.prism-icon)').length===1?[block]:[]
    const items=[]
    for(const child of block.children){
        if(child.tagName==='BR')continue
        const group=photosIn(child)
        if(!group.length)return []
        items.push(...group)
    }
    return items
}

export function arrangeNotePhotos(card){
    const prose=card.querySelector(':scope > .prose')
    const featured=card.querySelector(':scope > .note-photo')
    let blocks=[], items=[]
    function group(){
        if(!items.length)return
        const grid=document.createElement('div')
        grid.className='note-photos'
        grid.dataset.count=items.length
        blocks[0].before(grid)
        for(const item of items){
            const tile=document.createElement('div')
            tile.append(item)
            grid.append(tile)
        }
        for(const block of blocks)if(!grid.contains(block))block.remove()
        if(items.length===1){
            const img=grid.querySelector('img')
            const orient=()=>{
                const ratio=(img.naturalWidth || Number(img.getAttribute('width')))/(img.naturalHeight || Number(img.getAttribute('height')))
                grid.classList.toggle('portrait',ratio>0 && ratio<1)
                if(ratio>0 && ratio<1)grid.style.setProperty('--portrait-width',520*ratio+'px')
            }
            orient()
            if(!img.complete)img.addEventListener('load',orient,{once:true})
        }
        blocks=[]
        items=[]
    }
    for(const block of [...prose.childNodes]){
        if(block.nodeType===Node.COMMENT_NODE || block.nodeType===Node.TEXT_NODE && !block.textContent.trim())continue
        const photos=block.nodeType===Node.ELEMENT_NODE?photosIn(block):[]
        if(!photos.length){group();continue}
        blocks.push(block)
        items.push(...photos)
    }
    if(featured){
        if(!items.length)prose.append(featured)
        blocks.push(featured)
        items.push(featured)
    }
    group()
}
