<label>ชื่อ Agent <input name="name" required maxlength="120" value="{{ $agent?->name }}"></label>
<label>Provider <select name="provider">@foreach(['auto','gemini','openai','claude','ollama'] as $provider)<option value="{{ $provider }}" @selected($agent?->provider===$provider)>{{ $provider }}</option>@endforeach</select></label>
<label>Skill ประกอบ (ถ้ามี) <select name="studio_skill_id"><option value="">ไม่เลือก</option>@foreach($skills as $skill)<option value="{{ $skill->id }}" @selected($agent?->studio_skill_id===$skill->id)>{{ $skill->title }}</option>@endforeach</select></label>
<label>Instructions <textarea name="instructions" required maxlength="6000" rows="6">{{ $agent?->instructions }}</textarea></label>
