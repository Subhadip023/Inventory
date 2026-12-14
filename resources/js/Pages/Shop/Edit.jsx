import CardContainer from '@/Components/UI/CardContainer';
import FormInput from '@/Components/Form/FormInput';
import React from 'react';
import { Head, useForm } from '@inertiajs/react';
import storeImage from '@/Images/store.png'
import defultImgCDNs from '@/utils/defultImgCDNs';
import FormSelect from '@/Components/Form/FormSelect';
import axios from 'axios';
import SaveButton from '@/Components/Buttons/SaveButton';
import CancelButton from '@/Components/Buttons/CancelButton';
import {Link} from '@inertiajs/react';
import create_store from '@/Images/create_store.jpg'
import DashboardLayout from '@/Layouts/DashboardLayout';
import DeleteShopForm from './Partials/DeleteShopForm';
const Create = ({store, allCountry, allState, allCity, defult_selected_country_id, defult_selected_state_id }) => {
    const createForm = useForm({
        id: store.id,
        name: store.name || '',
        shop_email: store.shop_email || '',
        shop_phone_number: store.shop_phone_number || '',
        gst_number: store.gst_number || '',
        pan_number:store.pan_number || '',
        registration_number:  store.registration_number || '',
        reg_upi_id:store.reg_upi_id || '',
        wholesale_margin: store.wholesale_margin ?? 20,
        pincode: store.pincode || '',
        city: store.city || '',
        state:store.state ||  defult_selected_state_id,
        country: store.country || defult_selected_country_id,
        landmark:store.landmark || '',
        street_number: store.street_number || '',
        street_name:store.street_name || '',
    });

    const editShoreImageForm=useForm({
        logo:store.logo || '',
        shop_id: store.id,
    })


    const [file, setFile] = React.useState(null);
    const [citys, setCitys] = React.useState(allCity);

    const stateValueChange = (e) => {
        const stateId = e.target.value;
        createForm.setData('state', stateId);
        axios.post(route('getCity'), {
            state_id: stateId
        }).then(res => {
            setCitys(res.data)
        })

    }

    const submit = (e) => {
        e.preventDefault();
        createForm.put(route('shops.update', store.id));
    }


    const editLogochange = (e) => {
        const file = e.target.files[0];
        setFile(URL.createObjectURL(file));
        editShoreImageForm.setData('logo', file);
    }

    const saveChangeLogo = (e) => {
        e.preventDefault();
        editShoreImageForm.post(route("editShopeImage"));
    }

    return (
       <DashboardLayout>
         <section className='flex items-center justify-center h-full'>
            <Head title={'Create Shop'} />

            <CardContainer className='w-2/3 bg-white/95 dark:bg-gray-800/95'>

                <h1 className='text-2xl font-bold dark:text-white '>Edit Shop - {store.name}</h1>
                    <div className='border-b border-gray-300 mt-5'></div>
                <form onSubmit={submit}>
                    <div className='w-full p-5 flex items-center justify-center'>
                        <div className='w-1/2 p-5 '>
                            <div className='w-fit flex items-center justify-center dark:bg-slate-500  border-2 border-gray-300 hover:border-gray-400 hover:cursor-pointer ' onClick={() => document.getElementById('logo').click()}>
                                <img 
                                className='h-32' 
                                src={
                                    file 
                                    ? file 
                                    : (store?.logo 
                                        ? '/storage/' + store.logo 
                                        : defultImgCDNs.defaultLogoCDN)
                                } 
                                alt="Shop Logo" 
                                />
                                {editShoreImageForm.errors.logo && <span className='text-xs text-red-600'>{editShoreImageForm.errors.logo}</span>}
                                <input type="file" name="logo" id="logo" hidden onChange={editLogochange} accept='image/*' />
                            </div>
                                                            <button type='button' className=' text-green-600' onClick={saveChangeLogo}>Change</button>

                            <div className='my-2 flex items-center gap-x-2 '>

                                <FormSelect id='country' name='country' label='Country' options={allCountry} value={createForm.data.country} onChange={(e) => createForm.setData('country', e.target.value)} error={createForm.errors.country} defaultValue={defult_selected_country_id} />
                                <FormSelect id='state' name='state' label='State' options={allState} value={createForm.data.state} onChange={stateValueChange} error={createForm.errors.state} defaultValue={defult_selected_state_id} />
                                <FormSelect id='city' name='city' label='City' options={citys} value={createForm.data.city} onChange={(e) => createForm.setData('city', e.target.value)} error={createForm.errors.city} />

                            </div>

                            <div className='my-2 flex items-center gap-x-2 '>
                                <FormInput id={'pincode'} label='Pincode' type='number' placeholder='Enter Pincode' value={createForm.data.pincode} onChange={(e) => createForm.setData('pincode', e.target.value)} error={createForm.errors.pincode} widht='w-1/3' />
                                <FormInput id={'landmark'} label='Landmark' type='text' placeholder='Enter Landmark' value={createForm.data.landmark} onChange={(e) => createForm.setData('landmark', e.target.value)} error={createForm.errors.landmark} widht='w-2/3' />
                            </div>
                            <div className='my-2 flex items-center gap-x-2 '>
                                <FormInput id={'street_number'} label={'House Number'} type='number' placeholder='Enter House Number' value={createForm.data.street_number} onChange={(e) => createForm.setData('street_number', e.target.value)} error={createForm.errors.street_number} widht='w-1/3' />
                                <FormInput id={'street_name'} label={'Enter Street Name'} type='text' placeholder='Enter Street Name' value={createForm.data.street_name} onChange={(e) => createForm.setData('street_name', e.target.value)} error={createForm.errors.street_name} widht='w-2/3' />
                            </div>


                        </div>
                        <div className='w-1/2 p-5 '>
                            <FormInput id='name' label='Name' type='text' placeholder='Enter Shop Name' value={createForm.data.name} onChange={(e) => createForm.setData('name', e.target.value)} error={createForm.errors.name} />
                            <FormInput id='email' label='Email' type='email' placeholder='Enter Shop Email' error={createForm.errors.shop_email} value={createForm.data.shop_email} onChange={(e) => createForm.setData('shop_email', e.target.value)} />
                            <FormInput id='phone_number' label='Phone Number' type='number' placeholder='Enter Shop Phone Number' error={createForm.errors.shop_phone_number} value={createForm.data.shop_phone_number} onChange={(e) => createForm.setData('shop_phone_number', e.target.value)} />
                            <FormInput id='gst_number' label='GST Number' type='text' placeholder='Enter GST Number' error={createForm.errors.gst_number} value={createForm.data.gst_number} onChange={(e) => createForm.setData('gst_number', e.target.value)} />
                            <FormInput id='pan_number' label='PAN Number' type='text' placeholder='Enter PAN Number' error={createForm.errors.pan_number} value={createForm.data.pan_number} onChange={(e) => createForm.setData('pan_number', e.target.value)} />
                            <FormInput id='registration_number' label='Drug Licence No.' type='text' placeholder='e.g. WB/KOL/20B-12345, 21B-12346' error={createForm.errors.registration_number} value={createForm.data.registration_number} onChange={(e) => createForm.setData('registration_number', e.target.value)} />
                            <FormInput id='reg_upi_id' label='UPI ID (printed on invoices)' type='text' placeholder='e.g. shopname@okaxis' error={createForm.errors.reg_upi_id} value={createForm.data.reg_upi_id} onChange={(e) => createForm.setData('reg_upi_id', e.target.value)} />
                            {Number(store.type) === 2 && (
                                <div>
                                    <FormInput id='wholesale_margin' label='Wholesale margin (%)' type='number' placeholder='20' error={createForm.errors.wholesale_margin} value={createForm.data.wholesale_margin} onChange={(e) => createForm.setData('wholesale_margin', e.target.value)} />
                                    <p className='-mt-1 text-xs text-slate-500 dark:text-slate-400'>Used when a batch has no wholesale rate: billed at MRP without GST, less this %.</p>
                                </div>
                            )}
                        </div>
                    </div>

                    <div className='border-b border-gray-300 mb-5'></div>
                    <div className='flex justify-end w-full px-10 gap-x-2'>
                        <SaveButton onClick={submit} >Update Shop </SaveButton>
                        <CancelButton as={Link} href={route('store.dashboard',store.id)}>Cancel</CancelButton>
                    </div>
                </form>

                {store.can_delete && <DeleteShopForm store={store} className='mx-10 mt-8' />}
            </CardContainer>
        </section>
       </DashboardLayout>
    );
}

export default Create;
