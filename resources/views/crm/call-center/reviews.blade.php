<section class="card inq-box" id="rems-reviews">
    <div class="card-head"><h2>REMS Follow-up Reports</h2><small>Consultant, CRM and department review stages</small></div>
    <div class="card-body">
        @foreach(\App\Support\CallCenter::STAGES as $stage=>$label)
            @php
                $review=$reviews->get($stage);
                $rated=in_array($stage,['crm_first','crm_second'],true);
                $due=\App\Support\CallCenter::dueAt($q,$stage);
                $canReview=in_array($stage,$reviewStages,true) && $q->assigned_employee_id && (!$rated || $review || now()->gte($due)) && ($stage!=='crm_second' || $reviews->has('crm_first'));
            @endphp
            <div style="border-bottom:1px solid var(--border,#ddd);padding:12px 0">
                <h3>{{ $label }} · {{ $review?'Recorded':'Pending' }}</h3>
                @if($rated)
                    <p class="subtext">Due {{ $due->format('d-m-Y') }} @if($stage==='crm_second' && !$reviews->has('crm_first')) · First CRM review required @endif</p>
                @endif
                @if($review)
                    <p style="white-space:pre-wrap">{{ $review->note }}</p>
                    <p class="muted">{{ $review->rating ? 'Rating: '.$review->rating.'/5 · ' : '' }} Updated {{ \App\Support\Crm::date($review->updated_at) }}</p>
                @endif
                @if($canReview)
                    <form method="post" action="{{ route('crm.call-center.review',[$q->id,$stage]) }}">
                        @csrf
                        <div class="form-grid">
                            <div class="form-field full"><label for="review-{{ $stage }}">Report details</label><textarea required name="note" maxlength="5000" rows="3" id="review-{{ $stage }}">{{ $review->note ?? '' }}</textarea></div>
                            @if($rated)
                                <div class="form-field"><label for="rating-{{ $stage }}">Customer rating (1–5)</label><select required name="rating" id="rating-{{ $stage }}"><option value="">Select</option>
                                    @foreach(range(1,5) as $rating)
                                        <option value="{{ $rating }}" @selected((int)($review->rating??0)===$rating)>{{ $rating }}</option>
                                    @endforeach
                                </select></div>
                            @endif
                        </div>
                        <button class="btn primary" type="submit">{{ $review?'Update':'Save' }} {{ $label }}</button>
                    </form>
                @endif
            </div>
        @endforeach
    </div>
</section>
@if($canCommunicate)
<section class="card inq-box" id="communications">
    <div class="card-head"><h2>Send Email / SMS</h2></div>
    <div class="card-body">
        <p class="subtext">Sends only to the saved client contact. SMTP and SMS gateway must be configured; transport acceptance is not proof of delivery.</p>
        <form method="post" action="{{ route('crm.call-center.message',$q->id) }}">
            @csrf
            <div class="form-grid">
                <div class="form-field"><label>Channel</label><select name="channel"><option value="email">Email ({{ $q->client_email ?: 'No address' }})</option><option value="sms">SMS ({{ $q->client_phone ?: 'No number' }})</option></select></div>
                <div class="form-field"><label>Subject (email only)</label><input name="subject" maxlength="190"></div>
                <div class="form-field full"><label>Message</label><textarea required name="body" maxlength="2000" rows="4"></textarea></div>
                <label><input required type="checkbox" name="confirm" value="1"> Confirm this is an authorized client communication</label>
            </div>
            <button class="btn primary" type="submit">Send message</button>
        </form>
        <div class="table-wrap"><table class="data-table"><thead><tr><th>Channel</th><th>Recipient</th><th>Result</th><th>Time</th></tr></thead><tbody>
            @forelse($messages as $message)
                <tr><td>{{ $message->channel }}</td><td>{{ $message->recipient }}</td><td>{{ $message->status }}</td><td>{{ \App\Support\Crm::date($message->created_at) }}</td></tr>
            @empty
                <tr><td colspan="4">No messages recorded.</td></tr>
            @endforelse
        </tbody></table></div>
    </div>
</section>
@endif
