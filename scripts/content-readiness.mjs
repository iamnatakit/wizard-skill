import fs from 'node:fs';
import path from 'node:path';
import crypto from 'node:crypto';
import { fileURLToPath } from 'node:url';

// Read-only; no external downloads. Default validates public catalog, while
// --release additionally demands the complete private payload and owner attestation.
const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const release = process.argv.includes('--release');
const read = p => JSON.parse(fs.readFileSync(path.join(root, p), 'utf8'));
const catalog = read('resources/data/catalog.json');
const errors = [];
const validId = x => typeof x === 'string' && /^[a-zA-Z0-9_-]+$/.test(x);
const ids = new Set();
const folders = new Set();
const images = new Set();
const privateFiles = new Set();
const publicFiles = new Set(['resources/data/catalog.json', 'resources/data/presentation.json', 'public/css/reference.css']);
const categories = new Map();
function safeFile(relative) {
    const full = path.resolve(root, relative);
    if (!full.startsWith(root + path.sep)) return false;
    try {
        const stat = fs.lstatSync(full);
        return stat.isFile() && !stat.isSymbolicLink() && stat.size > 0
            && fs.realpathSync(full) === full;
    } catch { return false; }
}
function image(src) {
    if (typeof src !== 'string' || !/^\/images\/[a-zA-Z0-9_./-]+$/.test(src) || src.split('/').includes('..')) {
        errors.push('Invalid catalog image path'); return;
    }
    const relative = 'public' + src;
    images.add(relative); publicFiles.add(relative);
}
for (const item of catalog.categories) {
    if (!validId(item.slug) || !validId(item.folder) || categories.has(item.slug) || folders.has(item.folder)) {
        errors.push('Invalid or duplicate category'); continue;
    }
    categories.set(item.slug, item.folder); folders.add(item.folder);
    if (item.image != null) image(item.image);
}
for (const skill of catalog.skills) {
    if (!validId(skill.id) || ids.has(skill.id)) { errors.push('Invalid or duplicate skill ID'); continue; }
    ids.add(skill.id);
    if (categories.get(skill.category) !== skill.category_folder) errors.push('Skill/category mismatch: ' + skill.id);
    image(skill.image);
    privateFiles.add('storage/app/private/skills/' + skill.id + '.md');
}
for (const folder of folders) privateFiles.add('storage/app/private/downloads/category/' + folder + '.zip');
const ebookConfig = fs.readFileSync(path.join(root, 'config/downloads.php'), 'utf8');
for (const match of ebookConfig.matchAll(/'ebook-[0-9]+'\s*=>\s*'([a-zA-Z0-9_-]+\.zip)'/g)) {
    privateFiles.add('storage/app/private/downloads/ebook/' + match[1]);
}
privateFiles.add('storage/app/private/downloads/wizard-skill-complete.zip');
function collect(dir) {
    for (const entry of fs.readdirSync(path.join(root, dir), {withFileTypes: true})) {
        const relative = dir + '/' + entry.name;
        if (entry.isDirectory()) collect(relative);
        else publicFiles.add(relative);
    }
}
collect('public/images');
collect('resources/views');
const missingPublic = [...publicFiles].filter(p => !safeFile(p));
const missingPrivate = [...privateFiles].filter(p => !safeFile(p));
if (missingPublic.length) errors.push('Missing/invalid public assets: ' + missingPublic.join(', '));
if (ids.size !== 1010 || folders.size !== 30 || privateFiles.size !== 1046) errors.push('Unexpected baseline catalog/download count');
console.log(JSON.stringify({mode: release ? 'release' : 'ci', skills: ids.size, categories: folders.size, catalogImagePaths: images.size,
    publicAssetsChecked: publicFiles.size, missingPublic: missingPublic.length, expectedPrivate: privateFiles.size,
    missingPrivate: missingPrivate.length, rightsStatus: 'requires owner attestation'}, null, 2));
if (release) {
    if (missingPrivate.length) errors.push('Private payload incomplete: ' + missingPrivate.length + ' missing/invalid files');
    // Manifest stays outside Git; it is an attestation, not independent legal verification.
    let manifest;
    const manifestPath = 'storage/app/private/content-rights-manifest.json';
    try { if (safeFile(manifestPath)) manifest = read(manifestPath); } catch {}
    if (!manifest || typeof manifest.approved_by !== 'string' || !manifest.approved_by.trim()
        || !/^\d{4}-\d{2}-\d{2}$/.test(manifest.approved_at ?? '') || !manifest.files || typeof manifest.files !== 'object') {
        errors.push('No valid owner-approved rights manifest');
    } else {
        for (const p of [...publicFiles, ...privateFiles]) {
            const record = manifest.files[p];
            if (!record || record.approved !== true || typeof record.rights_basis !== 'string' || !record.rights_basis.trim()
                || !/^[a-f0-9]{64}$/.test(record.sha256 ?? '') || !safeFile(p)
                || crypto.createHash('sha256').update(fs.readFileSync(path.join(root, p))).digest('hex') !== record.sha256) {
                errors.push('Rights/hash gate failed: ' + p);
            }
        }
    }
}
if (errors.length) { console.error(errors.join('\n')); process.exitCode = 1; }
else if (!release && missingPrivate.length) console.log('CI only: private content is not required for automated fixture-based tests; production remains blocked.');
