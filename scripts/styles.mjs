import {readFileSync,writeFileSync} from 'node:fs'
import {transformSync} from 'esbuild'
import postcss from 'postcss'

const read = file => readFileSync(file,'utf8')
function compile(names, packed) {
  const css = names.map(name => name === 'site' ? read('style.css').split('*/').slice(1).join('*/') : read('assets/css/'+name+'.css')).join('\n')
  const root = postcss.parse(css)
  if (packed) {
    root.walkAtRules('font-face', rule => {if(rule.toString().includes('Prism')) rule.remove()})
    root.walkRules(rule=>{if(rule.selector.includes('.prism-fa') && !rule.selector.includes('svg'))rule.remove()})
  }
  root.walkDecls(decl=>{
    decl.value=decl.value.replace(/url\(['"]?(?:\.\.\/|assets\/)((?:icons|images)\/[\w/-]+\.svg)['"]?\)/g,
      (_,path)=>'url(data:image/svg+xml;base64,'+readFileSync('assets/'+path).toString('base64')+')')
    if(!packed) decl.value=decl.value.replaceAll('../fonts/','fonts/')
  })
  const result=transformSync(root.toString(),{loader:'css',minify:true,legalComments:'inline'})
  if (result.warnings.length) throw Error(JSON.stringify(result.warnings))
  return result.code
}
const admin = ['submit','icon-picker','icon-appearance','social','categories','editor-panels','bulk-webp','settings']
if (process.argv[2]) {
  const dir=process.argv[2]
  const front=['glass','original-toast','site','home-hero','streams','lists','archives','showcase','discovery','stats']
  writeFileSync(dir+'/style.css',read('style.css').split('*/')[0]+'*/\n'+compile(front,true))
  writeFileSync(dir+'/assets/admin.min.css',compile(admin,true))
} else writeFileSync('assets/admin.min.css',compile(admin,false))
